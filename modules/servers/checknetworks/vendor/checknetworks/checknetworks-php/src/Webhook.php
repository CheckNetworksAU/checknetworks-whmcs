<?php

declare (strict_types=1);
namespace CheckNetworks;

use InvalidArgumentException;
use JsonException;
/**
 * Checks a webhook delivery came from Check Networks and decodes it (#5746).
 *
 *     $event = Webhook::verify(
 *         file_get_contents('php://input'),
 *         $_SERVER['HTTP_X_CN_SIGNATURE'] ?? null,
 *         getenv('CN_WEBHOOK_SECRET'),
 *     );
 *
 * Every delivery carries `X-CN-Signature: t=<unix seconds>,v1=<signature>`,
 * the signature being the hex HMAC-SHA256 of `<t>.<raw body>` keyed with the
 * endpoint's secret. While a rotated secret overlaps the new one the header
 * carries a `v1` for each, `t=…,v1=<new>,v1=<old>`, and any one that matches
 * is enough. The scheme is the API's own, packages/core's WebhookSignature in
 * the platform, and the developer site's Receiving Webhooks page.
 *
 * Hand-written: build-clients.sh copies clients/php/src as it is and adds the
 * generated src/Api and src/Model beside it.
 */
final class Webhook
{
    public const SIGNATURE_HEADER = 'X-CN-Signature';
    /** How far, in seconds, `t` may be from now: 5 minutes, as the developer site says. */
    public const DEFAULT_TOLERANCE = 300;
    /**
     * @param  string  $body  the raw body, exactly the bytes received, before any framework parses it
     * @param  string|null  $header  the X-CN-Signature header; null when the request had none
     * @param  string  $secret  the endpoint's secret (`whsec_…`)
     * @param  int  $tolerance  how far, in seconds, the header's `t` may be from now
     *
     * @throws WebhookException when the delivery is refused; getCode() says why
     */
    public static function verify(string $body, ?string $header, string $secret, int $tolerance = self::DEFAULT_TOLERANCE): \CheckNetworks\WebhookEvent
    {
        if ($tolerance < 0) {
            throw new InvalidArgumentException('The tolerance is a number of seconds, 0 or more.');
        }
        if ($secret === '') {
            throw new InvalidArgumentException("Pass the endpoint's secret: it is empty.");
        }
        if ($header === null || preg_match('/^t=(\d{1,12})((?:,v1=[0-9a-f]{64})+)$/', trim($header), $m) !== 1) {
            throw \CheckNetworks\WebhookException::malformedHeader();
        }
        $expected = hash_hmac('sha256', $m[1] . '.' . $body, $secret);
        $matched = \false;
        // $m[2] is ",v1=<hex>" once per secret: drop the first ",v1=" and split.
        foreach (explode(',v1=', substr($m[2], 4)) as $signature) {
            // Every value is compared, so the time taken does not say which one matched.
            $matched = hash_equals($expected, $signature) || $matched;
        }
        if (!$matched) {
            throw \CheckNetworks\WebhookException::noMatchingSignature();
        }
        $age = abs(time() - (int) $m[1]);
        if ($age > $tolerance) {
            throw \CheckNetworks\WebhookException::staleTimestamp($age, $tolerance);
        }
        try {
            $envelope = json_decode($body, \true, 512, \JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw \CheckNetworks\WebhookException::invalidBody('it is not valid JSON', $e);
        }
        if (!is_array($envelope) || array_is_list($envelope)) {
            throw \CheckNetworks\WebhookException::invalidBody('it is not a JSON object');
        }
        if (!is_string($envelope['eventId'] ?? null) || !is_string($envelope['eventType'] ?? null)) {
            throw \CheckNetworks\WebhookException::invalidBody('it has no eventId or eventType');
        }
        return \CheckNetworks\WebhookEvent::fromEnvelope($envelope);
    }
}

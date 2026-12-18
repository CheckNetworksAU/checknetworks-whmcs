<?php

declare (strict_types=1);
namespace CheckNetworks;

use RuntimeException;
use Throwable;
/**
 * Webhook::verify() refused a delivery. getCode() says why, as one of the
 * constants below, and $reason says it as a word to log. The message never
 * holds the secret, a signature or the body.
 */
final class WebhookException extends RuntimeException
{
    /** The X-CN-Signature header is missing or is not `t=<unix seconds>,v1=<hex>[,v1=<hex>…]`. */
    public const MALFORMED_HEADER = 1;
    /** No `v1` in the header is the HMAC of the body under this secret: a forged or altered delivery, or the wrong secret. */
    public const NO_MATCHING_SIGNATURE = 2;
    /** The signature matches, but `t` is further from now than the tolerance: a replay, or a clock that is out. */
    public const STALE_TIMESTAMP = 3;
    /** The signature matches, but the body is not a JSON event (an object with `eventId` and `eventType`). */
    public const INVALID_BODY = 4;
    private const REASONS = [self::MALFORMED_HEADER => 'malformed_header', self::NO_MATCHING_SIGNATURE => 'no_matching_signature', self::STALE_TIMESTAMP => 'stale_timestamp', self::INVALID_BODY => 'invalid_body'];
    /** `malformed_header`, `no_matching_signature`, `stale_timestamp` or `invalid_body`. */
    public readonly string $reason;
    private function __construct(string $message, int $code, ?Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
        $this->reason = self::REASONS[$code];
    }
    public static function malformedHeader(): self
    {
        return new self('The X-CN-Signature header is missing or is not t=<unix seconds>,v1=<signature>.', self::MALFORMED_HEADER);
    }
    public static function noMatchingSignature(): self
    {
        return new self('No v1 signature in the X-CN-Signature header matches the body under this secret.', self::NO_MATCHING_SIGNATURE);
    }
    public static function staleTimestamp(int $age, int $tolerance): self
    {
        return new self("The delivery's timestamp is {$age} seconds from now; at most {$tolerance} is accepted.", self::STALE_TIMESTAMP);
    }
    public static function invalidBody(string $why, ?Throwable $previous = null): self
    {
        return new self("The delivery's body is not a webhook event: {$why}.", self::INVALID_BODY, $previous);
    }
}

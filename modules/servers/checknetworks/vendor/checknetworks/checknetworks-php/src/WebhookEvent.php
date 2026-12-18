<?php

declare (strict_types=1);
namespace CheckNetworks;

/**
 * A delivery's body, decoded, as Webhook::verify() returns it. The envelope's
 * fields are properties; `data` is the event's own fields, as an array, in the
 * shape Webhook event types gives for `eventType`. $envelope is the whole body,
 * so a field added later is there before this class names it.
 */
final class WebhookEvent
{
    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $envelope
     */
    public function __construct(public readonly string $eventId, public readonly string $eventType, public readonly ?string $occurredAt, public readonly array $data, public readonly ?int $sequence, public readonly ?string $apiVersion, public readonly bool $livemode, public readonly bool $test, public readonly ?string $accountId, public readonly ?string $resourceUrl, public readonly array $envelope)
    {
    }
    /**
     * @param  array<string, mixed>  $envelope  the decoded body, which has a string eventId and eventType
     */
    public static function fromEnvelope(array $envelope): self
    {
        $data = $envelope['data'] ?? [];
        return new self(eventId: $envelope['eventId'], eventType: $envelope['eventType'], occurredAt: is_string($envelope['occurredAt'] ?? null) ? $envelope['occurredAt'] : null, data: is_array($data) ? $data : [], sequence: is_int($envelope['sequence'] ?? null) ? $envelope['sequence'] : null, apiVersion: is_string($envelope['apiVersion'] ?? null) ? $envelope['apiVersion'] : null, livemode: ($envelope['livemode'] ?? \false) === \true, test: ($envelope['test'] ?? \false) === \true, accountId: is_string($envelope['accountId'] ?? null) ? $envelope['accountId'] : null, resourceUrl: is_string($envelope['resourceUrl'] ?? null) ? $envelope['resourceUrl'] : null, envelope: $envelope);
    }
}

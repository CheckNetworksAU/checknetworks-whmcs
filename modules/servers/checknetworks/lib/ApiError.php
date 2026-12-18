<?php

declare (strict_types=1);
namespace WHMCS\Module\Server\Checknetworks;

use RuntimeException;
/**
 * An answer from the Check Networks API that was not a success, with the
 * reason the API gave. Its message is what WHMCS shows the admin.
 *
 * The API's error body is `{"error": {"status", "code", "reason", "fields":
 * [{"field", "reason"}], "charge": {...}, ...}}` (components/schemas/Error.yaml).
 */
final class ApiError extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $error  the body's `error` object
     */
    public function __construct(public readonly int $status, public readonly string $errorCode, string $message, public readonly array $error = [])
    {
        parent::__construct($message, $status);
    }
    /**
     * @param  array<string, mixed>|null  $body
     */
    public static function fromResponse(int $status, ?array $body): self
    {
        $error = is_array($body['error'] ?? null) ? $body['error'] : [];
        $code = is_string($error['code'] ?? null) ? $error['code'] : '';
        $reason = is_string($error['reason'] ?? null) && trim($error['reason']) !== '' ? trim($error['reason']) : (is_string($body['detail'] ?? null) ? $body['detail'] : 'The Check Networks API answered ' . $status . '.');
        $fields = [];
        foreach (is_array($error['fields'] ?? null) ? $error['fields'] : [] as $field) {
            if (is_array($field) && isset($field['field'], $field['reason'])) {
                $fields[] = $field['field'] . ': ' . $field['reason'];
            }
            if (count($fields) === 3) {
                break;
            }
        }
        if ($fields !== []) {
            $reason .= ' (' . implode('; ', $fields) . ')';
        }
        return new self($status, $code, $reason, $error);
    }
    /** The early termination charge the API asked to be acknowledged, inc GST, or null. */
    public function chargeToAcknowledge(): ?string
    {
        if ($this->errorCode !== 'charge_acknowledgement_required') {
            return null;
        }
        $charge = $this->error['charge'] ?? null;
        return is_array($charge) && isset($charge['amountIncGst']) ? (string) $charge['amountIncGst'] : null;
    }
}

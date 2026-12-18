<?php

declare (strict_types=1);
namespace WHMCS\Module\Server\Checknetworks\Products;

use WHMCS\Module\Server\Checknetworks\EndUsers;
use WHMCS\Module\Server\Checknetworks\Fields;
use WHMCS\Module\Server\Checknetworks\Refused;
use WHMCS\Module\Server\Checknetworks\Service;
/**
 * An SMS sender: a number or sender ID our team approves. It waits as
 * pending until then (sms.senderApproved). Withdrawing it is the cancel.
 */
final class SmsSender extends \WHMCS\Module\Server\Checknetworks\Products\Product
{
    public function key(): string
    {
        return 'sms_sender';
    }
    public function label(): string
    {
        return 'SMS Sender';
    }
    public function create(Service $service): void
    {
        $sender = $service->field(Fields::SMS_SENDER);
        if ($sender === '') {
            throw new Refused('The order has no "' . Fields::SMS_SENDER . '": a mobile number or a sender ID of 3 to 11 letters and digits.');
        }
        $result = $service->api->post('/sms/senders', ['sender' => substr($sender, 0, 32), 'endUser' => EndUsers::forService($service), 'externalRef' => $service->externalRef()], $service->key('order'))['result'] ?? [];
        $service->link->ref = (string) ($result['id'] ?? '');
        $service->link->state = self::state((string) ($result['status'] ?? 'pending'));
        $service->save();
    }
    public function status(Service $service): array
    {
        $found = $service->api->get('/sms/senders', ['externalRef' => $service->externalRef()])['results'] ?? [];
        $sender = is_array($found) && isset($found[0]) ? $found[0] : null;
        if (is_array($sender)) {
            $service->link->state = self::state((string) ($sender['status'] ?? ''));
            $service->save();
        }
        return ['service' => $sender];
    }
    public function terminate(Service $service, bool $acknowledgeCharge): void
    {
        $service->api->delete('/sms/senders/' . rawurlencode($this->requireRef($service)), [], $service->key('withdraw'));
        $service->link->state = 'terminated';
        $service->save();
    }
    public function adminFields(Service $service): array
    {
        return ['Sender State' => $service->link->state];
    }
    private static function state(string $status): string
    {
        return match ($status) {
            'approved' => 'active',
            'rejected' => 'failed',
            'revoked', 'withdrawn' => 'terminated',
            'blocked' => 'suspended',
            default => 'ordered',
        };
    }
}

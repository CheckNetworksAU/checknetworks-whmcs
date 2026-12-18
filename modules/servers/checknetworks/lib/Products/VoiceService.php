<?php

declare (strict_types=1);
namespace WHMCS\Module\Server\Checknetworks\Products;

use WHMCS\Module\Server\Checknetworks\Refused;
use WHMCS\Module\Server\Checknetworks\Service;
/**
 * What Residential Lines and SIP trunks share: both are named by their SIP
 * username, suspend and resume always (000 still works while suspended),
 * change plan by PATCH, and cancel by DELETE with the early termination
 * charge acknowledged as a query parameter.
 */
abstract class VoiceService extends \WHMCS\Module\Server\Checknetworks\Products\Product
{
    /** `/residential-lines` or `/trunks`. */
    abstract protected function path(): string;
    public function status(Service $service): array
    {
        $line = $service->api->get($this->path() . '/' . rawurlencode($this->requireRef($service)))['result'] ?? [];
        $service->link->state = match ($line['status'] ?? null) {
            'active' => 'active',
            'suspended' => 'suspended',
            'cancelled' => 'terminated',
            default => $service->link->state,
        };
        $service->save();
        return ['service' => $line];
    }
    public function suspend(Service $service, string $reason): void
    {
        $service->api->post($this->path() . '/' . rawurlencode($this->requireRef($service)) . '/suspend', [], $service->key('suspend', (string) time()));
        $service->link->state = 'suspended';
        $service->save();
    }
    public function unsuspend(Service $service): void
    {
        $service->api->post($this->path() . '/' . rawurlencode($this->requireRef($service)) . '/resume', [], $service->key('resume', (string) time()));
        $service->link->state = 'active';
        $service->save();
    }
    public function cancelCharge(Service $service): ?string
    {
        if ($service->link->ref === null) {
            return null;
        }
        $quote = $service->api->get($this->path() . '/' . rawurlencode($service->link->ref) . '/cancel-quote')['result'] ?? [];
        if (($quote['cancellable'] ?? \true) === \false) {
            throw new Refused('This service cannot be cancelled yet: ' . ($quote['blockedReason'] ?? 'numbers are still on it') . '.');
        }
        return ($quote['chargeWaived'] ?? \false) || (float) ($quote['chargeIncGst'] ?? 0) <= 0 ? null : self::money($quote['chargeIncGst']);
    }
    public function terminate(Service $service, bool $acknowledgeCharge): void
    {
        $service->api->delete($this->path() . '/' . rawurlencode($this->requireRef($service)), $acknowledgeCharge ? ['acknowledgeEarlyTermination' => 'true'] : [], $service->key('cancel', $acknowledgeCharge ? 'ack' : 'plain'));
        $service->link->state = 'terminated';
        $service->save();
    }
    public function adminFields(Service $service): array
    {
        return ['SIP Username' => (string) ($service->link->ref ?? '—'), 'SIP Domain' => (string) ($service->link->data['sipDomain'] ?? '—')];
    }
    public function refresh(Service $service): string
    {
        $line = $this->status($service)['service'] ?? [];
        if (is_array($line) && isset($line['sipDomain'])) {
            $service->link->data['sipDomain'] = $line['sipDomain'];
            $service->save();
        }
        return 'success';
    }
    public function credentials(Service $service): array
    {
        if ($service->link->ref === null) {
            return [];
        }
        return array_filter(['SIP Username' => $service->link->ref, 'SIP Domain' => (string) ($service->link->data['sipDomain'] ?? '')]);
    }
    /**
     * The SIP password, shown once on create and kept only so the client
     * area can show it: WHMCS stores it encrypted in the service's password.
     *
     * @param  array<string, mixed>  $created
     */
    protected function keepCreated(Service $service, array $created): void
    {
        $service->link->ref = (string) ($created['username'] ?? $created['sipUsername'] ?? '');
        $service->link->data['sipDomain'] = $created['sipDomain'] ?? null;
        $service->link->state = 'active';
        $service->save();
        $model = $service->params['model'] ?? null;
        if (is_object($model) && isset($created['sipPassword'])) {
            $model->username = $service->link->ref;
            $model->password = function_exists('CheckNetworksWhmcs\Vendor\encrypt') ? encrypt((string) $created['sipPassword']) : (string) $created['sipPassword'];
            $model->save();
        }
    }
}

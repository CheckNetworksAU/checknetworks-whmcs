<?php

declare (strict_types=1);
namespace WHMCS\Module\Server\Checknetworks\Products;

use WHMCS\Module\Server\Checknetworks\EmergencyAddresses;
use WHMCS\Module\Server\Checknetworks\EndUsers;
use WHMCS\Module\Server\Checknetworks\Fields;
use WHMCS\Module\Server\Checknetworks\Refused;
use WHMCS\Module\Server\Checknetworks\Service;
/**
 * Bringing numbers over from another provider. The customer gives the
 * numbers and their current provider on the order form and accepts the
 * porting terms there (the order form's own terms tick box); the admin
 * names the trunk they will ring. Withdrawing it is the cancel. Ported
 * numbers then live on as numbers on our side.
 */
final class PortIn extends \WHMCS\Module\Server\Checknetworks\Products\Product
{
    public function key(): string
    {
        return 'port';
    }
    public function label(): string
    {
        return 'Number Port';
    }
    public function create(Service $service): void
    {
        $type = $service->field(Fields::PORT_TYPE) ?: 'CatA';
        if (!in_array($type, ['CatA', 'CatC', 'Mob', 'Inbound'], \true)) {
            throw new Refused('"' . Fields::PORT_TYPE . '" must be CatA, CatC, Mob or Inbound.');
        }
        $numbers = array_values(array_filter(array_map(fn(string $n) => preg_replace('/[^0-9#+]/', '', $n), preg_split('/[\r\n,]+/', $service->field(Fields::PORT_NUMBERS)) ?: [])));
        if ($numbers === []) {
            throw new Refused('The order has no numbers to port ("' . Fields::PORT_NUMBERS . '" field).');
        }
        if (!Fields::truthy($service->field(Fields::PORT_AUTHORITY))) {
            throw new Refused('The customer has not given their porting authority ("' . Fields::PORT_AUTHORITY . '" field).');
        }
        $trunk = $service->field(Fields::TRUNK);
        if ($trunk === '') {
            throw new Refused('Enter the SIP username the numbers will ring in the "' . Fields::TRUNK . '" field.');
        }
        $c = is_array($service->params['clientsdetails'] ?? null) ? $service->params['clientsdetails'] : [];
        $holder = trim((string) ($c['companyname'] ?? '')) ?: trim(($c['firstname'] ?? '') . ' ' . ($c['lastname'] ?? ''));
        $address = implode(', ', array_filter([$c['address1'] ?? '', $c['address2'] ?? '', $c['city'] ?? '', trim(($c['state'] ?? '') . ' ' . ($c['postcode'] ?? ''))]));
        $body = ['portType' => $type, 'numbers' => $numbers, 'trunk' => $trunk, 'emergencyAddressId' => EmergencyAddresses::forService($service), 'endUserName' => substr($holder, 0, 255), 'endUserAddress' => substr($address, 0, 500), 'contactName' => substr(trim(($c['firstname'] ?? '') . ' ' . ($c['lastname'] ?? '')) ?: $holder, 0, 255), 'contactEmail' => (string) ($c['email'] ?? ''), 'contactType' => 'sp', 'losingProvider' => substr($service->field(Fields::LOSING_PROVIDER), 0, 255), 'consents' => ['terms' => \true, 'portingAuthority' => \true], 'endUser' => EndUsers::forService($service), 'externalRef' => $service->externalRef(), 'cutoverAsap' => \true];
        $port = $service->api->post('/ports', $body, $service->key('order'))['result'] ?? [];
        $service->link->ref = (string) ($port['reference'] ?? '');
        $service->link->state = 'ordered';
        $service->save();
    }
    public function status(Service $service): array
    {
        $port = $service->api->get('/ports/' . rawurlencode($this->requireRef($service)))['result'] ?? [];
        $service->link->state = match ($port['group'] ?? null) {
            'completed' => 'active',
            'rejected' => 'failed',
            default => 'ordered',
        };
        $service->link->data['portState'] = $port['stateName'] ?? $port['state'] ?? null;
        $service->link->data['nextStep'] = $port['nextStep'] ?? null;
        $service->save();
        return ['service' => $port];
    }
    public function terminate(Service $service, bool $acknowledgeCharge): void
    {
        if ($service->link->state === 'active') {
            throw new Refused('The port has completed: cancel each number it brought over from the Check Networks portal.');
        }
        $service->api->post('/ports/' . rawurlencode($this->requireRef($service)) . '/withdraw', [], $service->key('withdraw'));
        $service->link->state = 'terminated';
        $service->save();
    }
    public function adminFields(Service $service): array
    {
        return ['Port Reference' => (string) ($service->link->ref ?? '—'), 'Port State' => (string) ($service->link->data['portState'] ?? '—'), 'Next Step' => (string) ($service->link->data['nextStep'] ?? '—')];
    }
}

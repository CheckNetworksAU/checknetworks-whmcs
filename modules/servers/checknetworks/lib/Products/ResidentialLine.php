<?php

declare (strict_types=1);
namespace WHMCS\Module\Server\Checknetworks\Products;

use WHMCS\Module\Server\Checknetworks\EmergencyAddresses;
use WHMCS\Module\Server\Checknetworks\EndUsers;
use WHMCS\Module\Server\Checknetworks\Refused;
use WHMCS\Module\Server\Checknetworks\Service;
final class ResidentialLine extends \WHMCS\Module\Server\Checknetworks\Products\VoiceService
{
    public function key(): string
    {
        return 'residential_line';
    }
    public function label(): string
    {
        return 'Residential Line';
    }
    protected function path(): string
    {
        return '/residential-lines';
    }
    public function create(Service $service): void
    {
        $plan = self::plan($service);
        $created = $service->api->post('/residential-lines', ['plan' => $plan, 'emergencyAddressId' => EmergencyAddresses::forService($service), 'name' => substr(trim((string) ($service->params['clientsdetails']['fullname'] ?? 'WHMCS service ' . $service->id())), 0, 120), 'endUser' => EndUsers::forService($service), 'externalRef' => $service->externalRef()], $service->key('order'))['result'] ?? [];
        $this->keepCreated($service, $created);
    }
    public function changePackage(Service $service): void
    {
        $service->api->patch('/residential-lines/' . rawurlencode($this->requireRef($service)), ['plan' => self::plan($service)], $service->key('plan', self::plan($service)));
    }
    private static function plan(Service $service): string
    {
        $plan = strtolower($service->option('Plan'));
        if (!in_array($plan, ['payg', 'ultimate'], \true)) {
            throw new Refused('Set the product\'s Plan module setting to payg or ultimate.');
        }
        return $plan;
    }
}

<?php

declare (strict_types=1);
namespace WHMCS\Module\Server\Checknetworks\Products;

use WHMCS\Module\Server\Checknetworks\EndUsers;
use WHMCS\Module\Server\Checknetworks\Refused;
use WHMCS\Module\Server\Checknetworks\Service;
/**
 * A fax plan: bundle or service, as the Plan setting says. Closing it is
 * the cancel. Its numbers are added in our portal.
 */
final class FaxPlan extends \WHMCS\Module\Server\Checknetworks\Products\Product
{
    public function key(): string
    {
        return 'fax';
    }
    public function label(): string
    {
        return 'Fax';
    }
    public function create(Service $service): void
    {
        $kind = strtolower($service->option('Plan')) ?: 'service';
        if (!in_array($kind, ['bundle', 'service'], \true)) {
            throw new Refused('Set the product\'s Plan module setting to bundle or service.');
        }
        $plan = $service->api->post('/fax/plans', ['kind' => $kind, 'endUser' => EndUsers::forService($service), 'externalRef' => $service->externalRef()], $service->key('order'))['result'] ?? [];
        $service->link->ref = (string) ($plan['id'] ?? '');
        $service->link->state = 'active';
        $service->save();
    }
    public function status(Service $service): array
    {
        $plan = $service->api->get('/fax/plans/' . rawurlencode($this->requireRef($service)))['result'] ?? [];
        $service->link->state = ($plan['status'] ?? 'open') === 'closed' ? 'terminated' : 'active';
        $service->save();
        return ['service' => $plan];
    }
    public function terminate(Service $service, bool $acknowledgeCharge): void
    {
        $service->api->delete('/fax/plans/' . rawurlencode($this->requireRef($service)), [], $service->key('close'));
        $service->link->state = 'terminated';
        $service->save();
    }
    public function adminFields(Service $service): array
    {
        return ['Fax Plan' => (string) ($service->link->ref ?? '—')];
    }
}

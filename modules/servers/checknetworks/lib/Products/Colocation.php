<?php

declare (strict_types=1);
namespace WHMCS\Module\Server\Checknetworks\Products;

use WHMCS\Module\Server\Checknetworks\EndUsers;
use WHMCS\Module\Server\Checknetworks\Refused;
use WHMCS\Module\Server\Checknetworks\Service;
/**
 * Colocation: an order our staff fulfil, which becomes a service. Cancelling
 * a live service is a request: staff remove the equipment, and it stays
 * billed until decommissioned. An order not yet fulfilled is withdrawn.
 */
final class Colocation extends \WHMCS\Module\Server\Checknetworks\Products\Product
{
    public function key(): string
    {
        return 'colocation';
    }
    public function label(): string
    {
        return 'Colocation';
    }
    public function create(Service $service): void
    {
        $site = $service->option('Site');
        $unit = strtolower($service->option('Plan'));
        if ($site === '' || !in_array($unit, ['full', 'half', 'ru', 'ru2', 'ru4', 'ru10'], \true)) {
            throw new Refused('Set the product\'s Site module setting and its Plan to the sell unit (full, half, ru, ru2, ru4 or ru10).');
        }
        $order = $service->api->post('/colocation/orders', ['siteId' => $site, 'sellUnit' => $unit, 'endUser' => EndUsers::forService($service), 'externalRef' => $service->externalRef()], $service->key('order'))['result'] ?? [];
        $service->link->orderId = (string) ($order['id'] ?? '');
        $service->link->ref = isset($order['service']['id']) ? (string) $order['service']['id'] : null;
        $service->link->state = 'ordered';
        $service->save();
    }
    public function status(Service $service): array
    {
        $order = null;
        if ($service->link->ref === null && $service->link->orderId) {
            $order = $service->api->get('/colocation/orders/' . rawurlencode($service->link->orderId))['result'] ?? [];
            if (isset($order['service']['id'])) {
                $service->link->ref = (string) $order['service']['id'];
            }
            if (($order['status'] ?? null) === 'cancelled') {
                $service->link->state = 'terminated';
            }
        }
        $colo = null;
        if ($service->link->ref !== null) {
            $colo = $service->api->get('/colocation/services/' . rawurlencode($service->link->ref))['result'] ?? [];
            $service->link->state = match ($colo['state'] ?? null) {
                'active' => empty($colo['cancellationRequestedAt']) ? 'active' : 'terminating',
                'suspended' => 'suspended',
                'decommissioned' => 'terminated',
                default => 'ordered',
            };
        }
        $service->save();
        return ['order' => $order, 'service' => $colo];
    }
    public function cancelCharge(Service $service): ?string
    {
        // The API names the charge when it refuses an unacknowledged cancel;
        // the module's terminate asks it that way (Module::terminate).
        return null;
    }
    public function terminate(Service $service, bool $acknowledgeCharge): void
    {
        if ($service->link->ref === null && $service->link->orderId) {
            $service->api->delete('/colocation/orders/' . rawurlencode($service->link->orderId), [], $service->key('withdraw'));
            $service->link->state = 'terminated';
            $service->save();
            return;
        }
        $service->api->delete('/colocation/services/' . rawurlencode($this->requireRef($service)), $acknowledgeCharge ? ['acknowledgeEarlyTermination' => 'true'] : [], $service->key('cancel', $acknowledgeCharge ? 'ack' : 'plain'));
        $service->link->state = 'terminating';
        $service->save();
    }
    public function adminFields(Service $service): array
    {
        return ['Colocation Service' => (string) ($service->link->ref ?? 'On order'), 'Check Networks Order' => (string) ($service->link->orderId ?? '—')];
    }
}

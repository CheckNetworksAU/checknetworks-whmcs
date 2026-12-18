<?php

declare (strict_types=1);
namespace WHMCS\Module\Server\Checknetworks\Products;

use WHMCS\Module\Server\Checknetworks\Fields;
use WHMCS\Module\Server\Checknetworks\Refused;
use WHMCS\Module\Server\Checknetworks\Service;
/**
 * NBN Enterprise Ethernet. It is ordered from a quote, not from the cart:
 * the order needs the class of service, bandwidth, term, mounting and site
 * contact chosen against the quote, and our staff process it by hand. So the
 * wholesaler places it on the quote in our portal (or the API), and the
 * WHMCS service is linked to it by the "Quote ID" field: Create finds the
 * order placed on that quote and follows its progress. Once it is live it
 * is a data service, suspended, changed and cancelled as one.
 */
final class EnterpriseEthernet extends \WHMCS\Module\Server\Checknetworks\Products\DataService
{
    public function key(): string
    {
        return 'enterprise_ethernet';
    }
    public function label(): string
    {
        return 'Enterprise Ethernet';
    }
    public function create(Service $service): void
    {
        $quote = $service->field(Fields::QUOTE);
        if ($quote === '') {
            throw new Refused('Enter the quote the order was placed on in the "' . Fields::QUOTE . '" field.');
        }
        $orders = $service->api->get('/nbn/enterprise-ethernet/orders', ['quoteId' => $quote])['results'] ?? [];
        $order = is_array($orders) ? $orders[0] ?? null : null;
        if (!is_array($order) || empty($order['id'])) {
            throw new Refused('No Enterprise Ethernet order has been placed on quote ' . $quote . ' yet: place it in the Check Networks portal, then run Create again.');
        }
        $service->link->orderId = (string) $order['id'];
        $service->link->ref = isset($order['serviceId']) ? (string) $order['serviceId'] : null;
        $service->link->state = 'ordered';
        $service->link->data['step'] = $order['enterpriseEthernetStep'] ?? null;
        $service->save();
    }
    public function status(Service $service): array
    {
        $order = null;
        if ($service->link->orderId) {
            $order = $service->api->get('/nbn/enterprise-ethernet/orders/' . rawurlencode($service->link->orderId))['result'] ?? [];
            if (!empty($order['serviceId']) && $service->link->ref === null) {
                $service->link->ref = (string) $order['serviceId'];
            }
            $service->link->data['step'] = $order['enterpriseEthernetStep'] ?? null;
            if (in_array($order['state'] ?? null, ['rejected', 'cancelled'], \true)) {
                $service->link->state = 'failed';
            }
        }
        return ['order' => $order, 'service' => $this->serviceStatus($service, null)];
    }
    public function changePackage(Service $service): void
    {
        throw new Refused('An Enterprise Ethernet change is quoted: ask for it in the Check Networks portal.');
    }
    public function adminFields(Service $service): array
    {
        return ['Check Networks Service' => (string) ($service->link->ref ?? '—'), 'Enterprise Ethernet Order' => (string) ($service->link->orderId ?? '—'), 'Order Step' => (string) ($service->link->data['step'] ?? '—')];
    }
}

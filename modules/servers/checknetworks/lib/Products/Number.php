<?php

declare (strict_types=1);
namespace WHMCS\Module\Server\Checknetworks\Products;

use WHMCS\Module\Server\Checknetworks\EmergencyAddresses;
use WHMCS\Module\Server\Checknetworks\EndUsers;
use WHMCS\Module\Server\Checknetworks\Fields;
use WHMCS\Module\Server\Checknetworks\Refused;
use WHMCS\Module\Server\Checknetworks\Service;
/**
 * A number. Ordering is asynchronous: POST /numbers answers 202 with an
 * order, and the number arrives with number.orderCompleted (or a refresh).
 * The number picked on the order form is held for 24 hours and ordered by
 * its hold. With no route given it is ordered as a spare, routed later in
 * our portal. Only Check Networks suspends a number, and it has no plan.
 */
final class Number extends \WHMCS\Module\Server\Checknetworks\Products\Product
{
    public function key(): string
    {
        return 'number';
    }
    public function label(): string
    {
        return 'Number';
    }
    public function create(Service $service): void
    {
        $type = $service->option('Number Type') ?: 'fixed';
        $body = ['type' => $type, 'endUser' => EndUsers::forService($service), 'externalRef' => $service->externalRef()];
        // The order form's picker writes a held number's holdId, or, for a
        // number we don't stock yet, "offer:" and its offerId.
        $hold = $service->field(Fields::HOLD);
        if (str_starts_with($hold, 'offer:')) {
            $body['offerId'] = substr($hold, 6);
        } elseif ($hold !== '') {
            $body['holdId'] = $hold;
        }
        $area = $service->field(Fields::AREA);
        if ($area !== '') {
            $body['szu'] = $area;
        } elseif ($type === 'fixed' && $hold === '') {
            throw new Refused('A geographic number needs its area ("' . Fields::AREA . '" field), chosen on the order form.');
        }
        $trunk = $service->field(Fields::TRUNK);
        if ($trunk === '') {
            $body['spare'] = \true;
        } else {
            $body['trunk'] = $trunk;
            $body['emergencyAddressId'] = EmergencyAddresses::forService($service);
        }
        $order = $service->api->post('/numbers', $body, $service->key('order'))['result'] ?? [];
        $service->link->orderId = (string) ($order['id'] ?? '');
        $service->link->state = 'ordered';
        $this->takeNumber($service, $order);
        $service->save();
    }
    public function status(Service $service): array
    {
        $order = null;
        if ($service->link->ref === null && $service->link->orderId) {
            $order = $service->api->get('/numbers/orders/' . rawurlencode($service->link->orderId))['result'] ?? [];
            if (($order['status'] ?? null) === 'failed') {
                $service->link->state = 'failed';
                $service->link->data['error'] = $order['error'] ?? null;
            }
            $this->takeNumber($service, $order);
        }
        $number = null;
        if ($service->link->ref !== null) {
            $number = $service->api->get('/numbers/' . rawurlencode($service->link->ref))['result'] ?? null;
            if (is_array($number) && isset($number['status'])) {
                $service->link->state = match ($number['status']) {
                    'cancelled' => 'terminated',
                    'releasing' => 'terminating',
                    'suspended' => 'suspended',
                    default => 'active',
                };
            }
        }
        $service->save();
        return ['order' => $order, 'service' => $number];
    }
    public function terminate(Service $service, bool $acknowledgeCharge): void
    {
        $service->api->delete('/numbers/' . rawurlencode($this->requireRef($service)), [], $service->key('cancel'));
        $service->link->state = 'terminating';
        $service->save();
    }
    public function adminFields(Service $service): array
    {
        return ['Number' => (string) ($service->link->ref ?? 'On order'), 'Check Networks Order' => (string) ($service->link->orderId ?? '—')];
    }
    /**
     * @param  array<string, mixed>  $order
     */
    private function takeNumber(Service $service, array $order): void
    {
        $number = $order['numbers'][0]['number'] ?? null;
        if (is_string($number) && $number !== '') {
            $service->link->ref = $number;
            $service->link->state = 'active';
            $model = $service->params['model'] ?? null;
            if (is_object($model)) {
                $model->domain = $number;
                $model->save();
            }
        }
    }
}

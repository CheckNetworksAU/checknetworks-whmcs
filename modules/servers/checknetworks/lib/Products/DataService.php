<?php

declare (strict_types=1);
namespace WHMCS\Module\Server\Checknetworks\Products;

use WHMCS\Module\Server\Checknetworks\ApiError;
use WHMCS\Module\Server\Checknetworks\EndUsers;
use WHMCS\Module\Server\Checknetworks\Fields;
use WHMCS\Module\Server\Checknetworks\Refused;
use WHMCS\Module\Server\Checknetworks\Service;
/**
 * NBN and Opticomm: the same calls on both; the location id (LOC… or OPC…)
 * says which network.
 *
 * A data order does not build the service by itself: it goes to the carrier
 * once its provisioning request stands. IPoE sends staticIp and ipv6 on the
 * order, which makes the request; PPPoE leaves them off and sends
 * POST /data/provisioning/pppoe straight after. The module always sends one.
 */
class DataService extends \WHMCS\Module\Server\Checknetworks\Products\Product
{
    public function key(): string
    {
        return 'data';
    }
    public function label(): string
    {
        return 'NBN and Opticomm';
    }
    public function create(Service $service): void
    {
        $locId = strtoupper($service->field(Fields::LOCATION));
        if (!preg_match('/^(LOC|OPC)[A-Z0-9]+$/', $locId)) {
            throw new Refused('The order has no location id (LOC… or OPC…) in its "' . Fields::LOCATION . '" field: run the address check on the order form, or enter it.');
        }
        if (!Fields::truthy($service->field(Fields::CONSENT))) {
            throw new Refused('The customer has not given their informed consent ("' . Fields::CONSENT . '" field), which the carrier requires before an order.');
        }
        $sku = $this->planAt($service, $locId);
        $ipoe = $service->option('Connection') === 'ipoe';
        $staticIp = $service->option('Static IP') === 'on';
        $ipv6 = $service->option('IPv6') === 'on';
        $body = ['locId' => $locId, 'bandwidthProductSku' => $sku, 'orderReference' => $service->externalRef(), 'informedConsent' => \true, 'endUser' => EndUsers::forService($service), 'endUserType' => self::endUserType($service), 'externalRef' => $service->externalRef()];
        if ($ipoe) {
            $body['staticIp'] = $staticIp;
            $body['ipv6'] = $ipv6;
        }
        $appointment = $service->field(Fields::APPOINTMENT);
        if ($appointment !== '') {
            $body['appointmentId'] = $appointment;
        }
        $order = $service->api->post('/data/orders', $body, $service->key('order'))['result'] ?? [];
        $orderId = (string) ($order['id'] ?? '');
        $service->link->orderId = $orderId;
        $service->link->ref = isset($order['serviceId']) ? (string) $order['serviceId'] : null;
        $service->link->state = 'ordered';
        $service->link->data['network'] = $order['network'] ?? null;
        $service->link->data['locId'] = $locId;
        $service->save();
        if (!$ipoe && ($order['actionRequired']['reason'] ?? null) === 'provisioningRequired') {
            $result = $service->api->post('/data/provisioning/pppoe', ['orderNumber' => $orderId, 'staticIp' => $staticIp, 'ipv6' => $ipv6], $service->key('pppoe', $orderId))['result'] ?? [];
            $service->link->data['pppoeUsername'] = $result['pppoeUsername'] ?? null;
            $service->link->data['pppoeRealm'] = $result['pppoeRealm'] ?? null;
            $service->save();
        }
    }
    public function status(Service $service): array
    {
        $order = null;
        if ($service->link->orderId !== null && $service->link->orderId !== '') {
            $order = $service->api->get('/data/orders/' . rawurlencode($service->link->orderId))['result'] ?? null;
            if (is_array($order) && !empty($order['serviceId']) && $service->link->ref === null) {
                $service->link->ref = (string) $order['serviceId'];
            }
        }
        return ['order' => $order, 'service' => $this->serviceStatus($service, $order)];
    }
    /**
     * Reads the live service and moves the link's state from it.
     *
     * @param  array<string, mixed>|null  $order
     * @return array<string, mixed>|null
     */
    protected function serviceStatus(Service $service, ?array $order): ?array
    {
        $detail = null;
        if ($service->link->ref !== null && $service->link->ref !== '') {
            $detail = $service->api->get('/data/services/' . rawurlencode($service->link->ref))['result'] ?? null;
        }
        if (is_array($detail)) {
            $service->link->state = match ($detail['status'] ?? null) {
                'Live' => 'active',
                'Suspended' => 'suspended',
                'Cancelled' => 'terminated',
                default => $service->link->state,
            };
        } elseif (is_array($order) && ($order['status'] ?? null) === 'Failed') {
            $service->link->state = 'failed';
        }
        $service->save();
        return is_array($detail) ? $detail : null;
    }
    public function suspend(Service $service, string $reason): void
    {
        $this->assertSuspendable($service);
        $service->api->post('/data/services/' . rawurlencode($this->requireRef($service)) . '/suspend', ['reason' => self::reason($reason, 'Suspended in WHMCS')], $service->key('suspend', (string) time()));
        $service->link->state = 'suspended';
        $service->save();
    }
    public function unsuspend(Service $service): void
    {
        $service->api->post('/data/services/' . rawurlencode($this->requireRef($service)) . '/resume', ['reason' => 'Unsuspended in WHMCS'], $service->key('resume', (string) time()));
        $service->link->state = 'active';
        $service->save();
    }
    public function changePackage(Service $service): void
    {
        $ref = $this->requireRef($service);
        $locId = (string) ($service->link->data['locId'] ?? '');
        $sku = $locId !== '' ? $this->planAt($service, $locId) : $service->option('Plan');
        $offer = $service->api->get('/data/services/' . rawurlencode($ref) . '/speed-change')['result'] ?? [];
        if (($offer['currentBandwidthProductSku'] ?? null) === $sku) {
            return;
        }
        if (($offer['offered'] ?? \true) === \false) {
            throw new Refused('A speed change is not offered for this service: ' . ($offer['notOfferedReason'] ?? 'no reason given') . '.');
        }
        $skus = array_column(is_array($offer['options'] ?? null) ? $offer['options'] : [], 'bandwidthProductSku');
        if ($skus !== [] && !in_array($sku, $skus, \true)) {
            throw new Refused('This service cannot move to ' . $sku . '. It can move to: ' . implode(', ', $skus) . '.');
        }
        $result = $service->api->post('/data/services/' . rawurlencode($ref) . '/speed-change', ['bandwidthProductSku' => $sku], $service->key('speed', $sku))['result'] ?? [];
        $service->link->data['speedChangeOrder'] = $result['orderId'] ?? null;
        $service->save();
    }
    public function cancelCharge(Service $service): ?string
    {
        if ($service->link->ref === null) {
            return null;
        }
        $quote = $service->api->get('/data/services/' . rawurlencode($service->link->ref) . '/disconnect-quote')['result'] ?? [];
        return ($quote['chargeWaived'] ?? \false) || (float) ($quote['chargeIncGst'] ?? 0) <= 0 ? null : self::money($quote['chargeIncGst']);
    }
    public function terminate(Service $service, bool $acknowledgeCharge): void
    {
        if ($service->link->ref === null && $service->link->state !== 'active') {
            throw new Refused('This service is still on order: there is no live service to cancel. A waiting order is cancelled by the carrier after 7 days.');
        }
        $body = $acknowledgeCharge ? ['acknowledgeEarlyTermination' => \true] : [];
        $service->api->post('/data/services/' . rawurlencode($this->requireRef($service)) . '/disconnect', $body, $service->key('disconnect', $acknowledgeCharge ? 'ack' : 'plain'));
        $service->link->state = 'terminating';
        $service->save();
    }
    public function adminFields(Service $service): array
    {
        $rows = ['Check Networks Service' => (string) ($service->link->ref ?? '—'), 'Check Networks Order' => (string) ($service->link->orderId ?? '—')];
        if (!empty($service->link->data['pppoeUsername'])) {
            $rows['PPPoE Username'] = $service->link->data['pppoeUsername'] . '@' . ($service->link->data['pppoeRealm'] ?? '');
        }
        return $rows;
    }
    public function adminButtons(): array
    {
        return ['Refresh' => 'refresh', 'Run Diagnostics' => 'diagnostics', 'Kick Session' => 'kickSession', 'Show Appointment Times' => 'appointmentTimes', 'Book Appointment' => 'bookAppointment'];
    }
    public function credentials(Service $service): array
    {
        if (empty($service->link->data['pppoeUsername'])) {
            return [];
        }
        return ['PPPoE Username' => $service->link->data['pppoeUsername'] . '@' . ($service->link->data['pppoeRealm'] ?? '')];
    }
    public function diagnostics(Service $service): string
    {
        $ref = $this->requireRef($service);
        $types = $service->api->get('/data/services/' . rawurlencode($ref) . '/diagnostics/types')['results'] ?? [];
        // The first test that needs no inputs: the button has nowhere to ask for them.
        $code = null;
        foreach (is_array($types) ? $types : [] as $type) {
            if (is_array($type) && is_string($type['code'] ?? null) && ($type['inputs'] ?? []) === []) {
                $code = $type['code'];
                break;
            }
        }
        if ($code === null) {
            throw new Refused('No diagnostic without inputs is offered for this service: run one from the Check Networks portal.');
        }
        $test = $service->api->post('/data/services/' . rawurlencode($ref) . '/diagnostics', ['test' => $code], $service->key('diagnostics', (string) time()))['result'] ?? [];
        $service->link->data['lastDiagnostic'] = $test['id'] ?? null;
        $service->save();
        return 'success';
    }
    public function kickSession(Service $service): string
    {
        $service->api->delete('/data/radius/' . rawurlencode($this->requireRef($service)) . '/session');
        return 'success';
    }
    /**
     * Reads the order's appointment times into the service, for the admin
     * (and the client area) to choose one.
     */
    public function appointmentTimes(Service $service): string
    {
        $orderId = $service->link->orderId;
        if ($orderId === null || $orderId === '') {
            throw new Refused('This service has no order waiting for an appointment.');
        }
        $slots = $service->api->get('/data/orders/' . rawurlencode($orderId) . '/timeslots')['result'] ?? [];
        $service->link->data['timeslots'] = $slots;
        $service->save();
        return 'success';
    }
    /**
     * Answers a waiting order with the appointment id in the "Appointment"
     * field (reserved through our portal or the order form).
     */
    public function bookAppointment(Service $service): string
    {
        $orderId = $service->link->orderId;
        $appointment = $service->field(Fields::APPOINTMENT);
        if ($orderId === null || $orderId === '' || $appointment === '') {
            throw new Refused('Enter the reserved appointment id in the "' . Fields::APPOINTMENT . '" field first.');
        }
        $service->api->patch('/data/orders/' . rawurlencode($orderId), ['appointmentId' => $appointment], $service->key('appointment', $appointment));
        return 'success';
    }
    /**
     * The plan's SKU at this address. The Plan setting holds the price
     * list's productSku (GET /account/pricing, selectBy qualification): a
     * plan is chosen per address, so the address is qualified and the
     * available plan with that productSku gives the SKU to order. A Plan
     * setting that is already one of the address's SKUs is taken as it is.
     */
    private function planAt(Service $service, string $locId): string
    {
        $plan = $service->option('Plan');
        if ($plan === '') {
            throw new Refused('Set the product\'s Plan module setting (the prices page fills it).');
        }
        $sq = $service->api->get('/data/sq/' . rawurlencode($locId))['result'] ?? [];
        if (($sq['serviceable'] ?? \true) === \false) {
            throw new Refused('The address ' . $locId . ' cannot be serviced: ' . ($sq['status'] ?? 'not serviceable') . '.');
        }
        foreach (is_array($sq['availablePlans'] ?? null) ? $sq['availablePlans'] : [] as $available) {
            if (is_array($available) && (($available['productSku'] ?? null) === $plan || ($available['sku'] ?? null) === $plan)) {
                return (string) $available['sku'];
            }
        }
        throw new Refused('The plan ' . $plan . ' is not available at ' . $locId . '. Choose another plan for this address.');
    }
    private function assertSuspendable(Service $service): void
    {
        try {
            $detail = $service->api->get('/data/services/' . rawurlencode($this->requireRef($service)))['result'] ?? [];
        } catch (ApiError $e) {
            if ($e->status === 404) {
                throw new Refused('Check Networks has no live service with this reference.');
            }
            throw $e;
        }
        $suspension = is_array($detail['suspension'] ?? null) ? $detail['suspension'] : [];
        if (($suspension['offered'] ?? \false) !== \true) {
            throw new Refused('We cannot suspend this service: ' . ($suspension['notOfferedReason'] ?? 'suspension is offered only where Check Networks runs the sign-in') . '.');
        }
    }
    private static function endUserType(Service $service): string
    {
        $company = trim((string) ($service->params['clientsdetails']['companyname'] ?? ''));
        return $company !== '' ? 'Business' : 'Residential';
    }
    private static function reason(string $reason, string $fallback): string
    {
        $reason = trim($reason);
        return strlen($reason) >= 3 ? substr($reason, 0, 500) : $fallback;
    }
}

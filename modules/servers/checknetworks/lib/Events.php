<?php

declare (strict_types=1);
namespace WHMCS\Module\Server\Checknetworks;

/**
 * Our webhook events, and the same events read back from GET /events after
 * downtime. Each is acted on once (deduped on eventId). The event names the
 * service by its externalRef (whmcs-<service id>, #5743), or else by the
 * order or our reference. The module re-reads the service, as our webhook
 * guide asks, by running its own Refresh through WHMCS, then moves the
 * WHMCS service to Active, Suspended or Terminated to match and notes the
 * event in the client's activity log.
 */
final class Events
{
    /** Events that only move a service along: re-read it and note them. */
    private const FOLLOWED = ['service.provisioned', 'service.suspended', 'service.resumed', 'service.disconnected', 'service.ceaseScheduled', 'order.statusChanged', 'order.appointmentRequired', 'order.ntdFull', 'order.provisioningRequired', 'order.delayed', 'appointment.booked', 'appointment.rescheduled', 'appointment.cancelled', 'number.orderCompleted', 'number.orderFailed', 'number.suspended', 'number.reactivated', 'number.released', 'port.actionRequired', 'port.testRoutingStarted', 'port.objectionWindowOpened', 'fax.planOpened', 'fax.planClosed', 'sms.senderApproved', 'sms.senderDeclined', 'sms.senderRevoked', 'sms.senderBlocked', 'sms.senderUnblocked', 'vpn.userReady', 'vpn.userRemoved', 'colocation.orderStatusChanged', 'colocation.cancellationRequested', 'colocation.cancellation.withdrawn', 'trunk.planChanged', 'data.ipv4.approved', 'data.ipv4.declined'];
    public function __construct(private readonly \WHMCS\Module\Server\Checknetworks\Store $store, private readonly \WHMCS\Module\Server\Checknetworks\Whmcs $whmcs)
    {
    }
    /**
     * @param  array<string, mixed>  $data  the event's data
     * @return string what was done, for the log
     */
    public function handle(string $eventId, string $type, array $data, bool $test = \false): string
    {
        if ($test) {
            return 'test event ignored';
        }
        if (!in_array($type, self::FOLLOWED, \true)) {
            return 'not followed';
        }
        if (!$this->store->claimEvent($eventId)) {
            return 'already handled';
        }
        try {
            return $this->act($type, $data);
        } catch (\Throwable $e) {
            $this->store->releaseEvent($eventId);
            throw $e;
        }
    }
    /**
     * Reads every event since the last one handled from GET /events (kept
     * 30 days) and handles each as the webhook would: those already handled
     * are skipped by their eventId. For downtime, and a webhook not yet set up.
     *
     * @return int the events read
     */
    public function catchUp(\WHMCS\Module\Server\Checknetworks\Api $api): int
    {
        $after = $this->store->setting('last_event_id');
        $query = $after !== null && $after !== '' ? ['after' => $after, 'perPage' => 200] : ['since' => (new \DateTimeImmutable('-2 days'))->format('Y-m-d'), 'perPage' => 200];
        $read = 0;
        $cursor = null;
        do {
            $page = $api->get('/events', $cursor !== null ? ['cursor' => $cursor, 'perPage' => 200] : $query);
            foreach (is_array($page['results'] ?? null) ? $page['results'] : [] as $event) {
                if (!is_array($event) || !isset($event['eventId'], $event['eventType'])) {
                    continue;
                }
                $this->handle((string) $event['eventId'], (string) $event['eventType'], is_array($event['data'] ?? null) ? $event['data'] : [], (bool) ($event['test'] ?? \false));
                $this->store->saveSetting('last_event_id', (string) $event['eventId']);
                $read++;
            }
            $cursor = is_string($page['nextCursor'] ?? null) ? $page['nextCursor'] : null;
        } while ($cursor !== null);
        return $read;
    }
    /**
     * @param  array<string, mixed>  $data
     */
    private function act(string $type, array $data): string
    {
        $link = $this->find($data);
        if ($link === null) {
            return 'no WHMCS service';
        }
        $before = $link->state;
        $refresh = $this->whmcs->api('ModuleCustom', ['serviceid' => $link->serviceId, 'func_name' => 'refresh']);
        $after = $this->store->link($link->serviceId) ?? $link;
        $status = match (\true) {
            $type === 'service.suspended' || $after->state === 'suspended' => 'Suspended',
            $type === 'service.disconnected' || $after->state === 'terminated' => 'Terminated',
            in_array($type, ['service.provisioned', 'service.resumed', 'number.orderCompleted', 'sms.senderApproved', 'vpn.userReady'], \true) || $after->state === 'active' && $before !== 'active' => 'Active',
            default => null,
        };
        if ($status !== null) {
            $this->whmcs->api('UpdateClientProduct', ['serviceid' => $link->serviceId, 'status' => $status]);
        }
        $clientId = (int) ($this->whmcs->api('GetClientsProducts', ['serviceid' => $link->serviceId])['products']['product'][0]['clientid'] ?? 0);
        $this->whmcs->log(self::describe($type, $data) . ' (service #' . $link->serviceId . ')' . (($refresh['result'] ?? 'success') !== 'success' ? ' — refresh failed: ' . ($refresh['message'] ?? '') : ''), $clientId);
        return $status !== null ? 'service set ' . $status : 'noted';
    }
    /**
     * @param  array<string, mixed>  $data
     */
    private function find(array $data): ?\WHMCS\Module\Server\Checknetworks\ServiceLink
    {
        foreach (['externalRef', 'serviceExternalRef'] as $key) {
            $ref = $data[$key] ?? null;
            if (is_string($ref) && preg_match('/^whmcs-(\d+)$/', $ref, $m)) {
                $link = $this->store->link((int) $m[1]);
                if ($link !== null) {
                    return $link;
                }
            }
        }
        foreach (['orderId', 'delayedOrderId'] as $key) {
            if (is_string($data[$key] ?? null) && ($link = $this->store->linkByOrder($data[$key])) !== null) {
                return $link;
            }
        }
        $refs = ['data' => $data['serviceId'] ?? null, 'enterprise_ethernet' => $data['serviceId'] ?? null, 'sip_trunk' => $data['serviceId'] ?? null, 'number' => $data['number'] ?? null, 'port' => $data['portReference'] ?? null, 'fax' => $data['faxPlanId'] ?? null, 'sms_sender' => $data['id'] ?? null, 'vpn' => $data['id'] ?? null, 'colocation' => $data['serviceId'] ?? $data['service']['id'] ?? null];
        foreach ($refs as $product => $ref) {
            if (is_string($ref) && $ref !== '' && ($link = $this->store->linkByRef($product, $ref)) !== null) {
                return $link;
            }
        }
        return null;
    }
    /**
     * @param  array<string, mixed>  $data
     */
    private static function describe(string $type, array $data): string
    {
        $words = ucfirst(strtolower(trim((string) preg_replace('/([A-Z])/', ' $1', str_replace(['.', '_'], ' ', $type)))));
        $extra = $data['outcome'] ?? $data['status'] ?? $data['reason'] ?? null;
        return $words . (is_string($extra) && $extra !== '' ? ': ' . $extra : '');
    }
}

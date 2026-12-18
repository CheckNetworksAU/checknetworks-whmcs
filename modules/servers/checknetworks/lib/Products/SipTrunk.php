<?php

declare (strict_types=1);
namespace WHMCS\Module\Server\Checknetworks\Products;

use WHMCS\Module\Server\Checknetworks\EndUsers;
use WHMCS\Module\Server\Checknetworks\Fields;
use WHMCS\Module\Server\Checknetworks\Refused;
use WHMCS\Module\Server\Checknetworks\Service;
/**
 * A SIP trunk. An upgrade applies now; a downgrade applies at the next
 * cycle, as the API schedules it.
 */
final class SipTrunk extends \WHMCS\Module\Server\Checknetworks\Products\VoiceService
{
    public function key(): string
    {
        return 'sip_trunk';
    }
    public function label(): string
    {
        return 'SIP Trunk';
    }
    protected function path(): string
    {
        return '/trunks';
    }
    public function create(Service $service): void
    {
        $callerId = $service->field(Fields::CALLER_ID);
        if ($callerId === '') {
            throw new Refused('The order has no "' . Fields::CALLER_ID . '": the number the trunk shows when it calls.');
        }
        $plan = self::plan($service);
        $body = ['name' => substr(trim((string) ($service->params['clientsdetails']['companyname'] ?? '')) ?: 'WHMCS service ' . $service->id(), 0, 120), 'defaultCallerId' => $callerId, 'endUser' => EndUsers::forService($service), 'externalRef' => $service->externalRef()] + $plan;
        $created = $service->api->post('/trunks', $body, $service->key('order'))['result'] ?? [];
        $this->keepCreated($service, $created);
    }
    public function changePackage(Service $service): void
    {
        $plan = self::plan($service);
        $service->api->patch('/trunks/' . rawurlencode($this->requireRef($service)), $plan, $service->key('plan', implode('-', $plan)));
    }
    /**
     * @return array{type: string, channels?: int}
     */
    private static function plan(Service $service): array
    {
        $type = strtolower($service->option('Plan'));
        if (!in_array($type, ['payg', 'ultimate'], \true)) {
            throw new Refused('Set the product\'s Plan module setting to payg or ultimate.');
        }
        $body = ['type' => $type];
        $channels = (int) $service->option('Channels');
        if ($type === 'ultimate') {
            if ($channels < 1 || $channels > 100) {
                throw new Refused('An ultimate trunk needs its Channels module setting, from 1 to 100.');
            }
            $body['channels'] = $channels;
        } elseif ($channels > 0) {
            $body['channels'] = min($channels, 100);
        }
        return $body;
    }
}

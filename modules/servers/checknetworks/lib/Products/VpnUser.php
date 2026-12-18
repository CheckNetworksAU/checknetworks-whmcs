<?php

declare (strict_types=1);
namespace WHMCS\Module\Server\Checknetworks\Products;

use WHMCS\Module\Server\Checknetworks\EndUsers;
use WHMCS\Module\Server\Checknetworks\Refused;
use WHMCS\Module\Server\Checknetworks\Service;
/**
 * A VPN user (one seat) in the group the VPN Group setting names. Made
 * asynchronously: 202, then vpn.userReady. The customer downloads their
 * profile from the client area. Removing the user is the cancel.
 */
final class VpnUser extends \WHMCS\Module\Server\Checknetworks\Products\Product
{
    public function key(): string
    {
        return 'vpn';
    }
    public function label(): string
    {
        return 'VPN';
    }
    public function create(Service $service): void
    {
        $group = $service->option('VPN Group');
        if (!preg_match('/^[0-9a-f-]{36}$/i', $group)) {
            throw new Refused('Set the product\'s VPN Group module setting to the id of a VPN group.');
        }
        $name = trim((string) ($service->params['clientsdetails']['fullname'] ?? '')) ?: 'WHMCS service ' . $service->id();
        $result = $service->api->post('/vpn/users', ['groupId' => $group, 'users' => [['displayName' => substr($name, 0, 120), 'externalRef' => $service->externalRef()]], 'endUser' => EndUsers::forService($service)], $service->key('order'))['result'] ?? [];
        $service->link->ref = (string) ($result['users'][0]['id'] ?? '');
        $service->link->state = 'ordered';
        $service->save();
    }
    public function status(Service $service): array
    {
        $user = $service->api->get('/vpn/users/' . rawurlencode($this->requireRef($service)))['result'] ?? [];
        $service->link->state = match ($user['state'] ?? null) {
            'active' => 'active',
            'suspended' => 'suspended',
            default => 'ordered',
        };
        $service->save();
        return ['service' => $user];
    }
    public function terminate(Service $service, bool $acknowledgeCharge): void
    {
        $service->api->delete('/vpn/users/' . rawurlencode($this->requireRef($service)), [], $service->key('remove'));
        $service->link->state = 'terminated';
        $service->save();
    }
    public function adminFields(Service $service): array
    {
        return ['VPN User' => (string) ($service->link->ref ?? '—')];
    }
}

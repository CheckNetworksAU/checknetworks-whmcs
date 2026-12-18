<?php

declare (strict_types=1);
namespace WHMCS\Module\Server\Checknetworks;

use CheckNetworks\CheckNetworks;
use InvalidArgumentException;
/**
 * The API key from the WHMCS server record: Username is the client ID and
 * Password the client secret, whose prefix picks the sandbox (cn_test_) or
 * production (cn_live_). Hostname, when set, overrides the base URL, for a
 * staging platform.
 */
final class Connection
{
    /**
     * The scopes the module asks for. A key without one of them still works
     * for the products that don't need it; Test Connection names the gaps.
     */
    public const SCOPES = ['account:read', 'end-users:read', 'end-users:create', 'end-users:update', 'end-users:sign-in', 'data:read', 'data:create', 'data:update', 'data:delete', 'voice:read', 'voice:create', 'voice:update', 'voice:delete', 'secrets:read', 'fax:read', 'fax:create', 'fax:delete', 'sms-senders:read', 'sms-senders:create', 'vpn:read', 'vpn:create', 'vpn:update', 'vpn:delete', 'vpn:credentials', 'colocation:read', 'colocation:create', 'colocation:delete', 'billing:read', 'webhooks:read'];
    /** @var array<string, Api> */
    private static array $cache = [];
    /**
     * @param  array<string, mixed>  $params  WHMCS module parameters
     */
    public static function api(array $params): \WHMCS\Module\Server\Checknetworks\Api
    {
        $id = trim((string) ($params['serverusername'] ?? ''));
        $secret = trim((string) ($params['serverpassword'] ?? ''));
        if ($id === '' || $secret === '') {
            throw new \WHMCS\Module\Server\Checknetworks\Refused('Enter the API client ID as the server Username and the client secret as its Password.');
        }
        $host = trim((string) ($params['serverhostname'] ?? ''));
        $baseUrl = $host === '' ? null : (str_starts_with($host, 'http') ? $host : 'https://' . $host . '/v2');
        $cacheKey = hash('sha256', $id . "\x00" . $secret . "\x00" . ($baseUrl ?? ''));
        if (!isset(self::$cache[$cacheKey])) {
            try {
                self::$cache[$cacheKey] = new \WHMCS\Module\Server\Checknetworks\Api(CheckNetworks::create($id, $secret, self::SCOPES, $baseUrl, guzzle: ['timeout' => 100, 'connect_timeout' => 10]));
            } catch (InvalidArgumentException $e) {
                throw new \WHMCS\Module\Server\Checknetworks\Refused('The client secret should start with cn_test_ (sandbox) or cn_live_ (production); to use another platform, set its address as the server Hostname.');
            }
        }
        return self::$cache[$cacheKey];
    }
    /** For tests: the Api every call will use. */
    public static function fake(\WHMCS\Module\Server\Checknetworks\Api $api, array $params = []): void
    {
        $cacheKey = hash('sha256', ($params['serverusername'] ?? 'test') . "\x00" . ($params['serverpassword'] ?? 'cn_test_x') . "\x00");
        self::$cache[$cacheKey] = $api;
    }
    public static function forget(): void
    {
        self::$cache = [];
    }
}

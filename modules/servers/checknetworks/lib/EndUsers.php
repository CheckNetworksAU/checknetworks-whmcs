<?php

declare (strict_types=1);
namespace WHMCS\Module\Server\Checknetworks;

/**
 * The WHMCS client as our end user. Found by externalRef (the WHMCS client
 * id, #5744), or made from the client's details the first time one of their
 * services is ordered. Every service is ordered for it, so the wholesaler
 * sees its customers in our portal as it sees them in WHMCS. Each is marked
 * not billed through the platform (isBilled false): WHMCS bills them.
 */
final class EndUsers
{
    public static function externalRef(int $clientId): string
    {
        return 'whmcs-client-' . $clientId;
    }
    /**
     * Our end user number for the service's WHMCS client.
     */
    public static function forService(\WHMCS\Module\Server\Checknetworks\Service $service): string
    {
        if ($service->link->endUser !== null && $service->link->endUser !== '') {
            return $service->link->endUser;
        }
        $ref = self::externalRef($service->clientId());
        $found = $service->api->get('/end-users', ['externalRef' => $ref, 'status' => 'all']);
        $existing = $found['results'][0]['endUser'] ?? null;
        $endUser = is_string($existing) && $existing !== '' ? $existing : (string) ($service->api->post('/end-users', self::details($service->params, $ref), 'whmcs:client:' . $service->clientId() . ':end-user')['result']['endUser'] ?? '');
        if ($endUser === '') {
            throw new \WHMCS\Module\Server\Checknetworks\ApiError(0, 'no_end_user', 'The Check Networks API did not return an end user for this client.');
        }
        // WHMCS bills this customer, so the platform never does, even for a
        // wholesaler who bills its other end users through us. A repeat
        // changes nothing, so it is sent on every first order of a service.
        $service->api->patch('/end-users/' . rawurlencode($endUser) . '/settings', ['isBilled' => \false], 'whmcs:client:' . $service->clientId() . ':not-billed');
        $service->link->endUser = $endUser;
        return $endUser;
    }
    /**
     * The create body from WHMCS's clientsdetails. Billing stays with the
     * wholesaler: we send the customer nothing (invoiceDelivery none).
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public static function details(array $params, string $externalRef): array
    {
        $c = is_array($params['clientsdetails'] ?? null) ? $params['clientsdetails'] : [];
        $name = trim((string) ($c['firstname'] ?? '') . ' ' . (string) ($c['lastname'] ?? ''));
        $company = trim((string) ($c['companyname'] ?? ''));
        $body = ['type' => $company !== '' ? 'business' : 'residential', 'name' => substr($name !== '' ? $name : ($company !== '' ? $company : 'WHMCS client ' . ($params['userid'] ?? '')), 0, 255), 'externalRef' => $externalRef, 'email' => self::nullable($c['email'] ?? null, 255), 'phone' => self::nullable($c['phonenumberformatted'] ?? $c['phonenumber'] ?? null, 32), 'invoiceDelivery' => 'none'];
        if ($company !== '') {
            $body['businessName'] = substr($company, 0, 255);
            $abn = preg_replace('/\D/', '', (string) ($c['tax_id'] ?? ''));
            if (is_string($abn) && strlen($abn) === 11) {
                $body['abn'] = $abn;
            }
        }
        $address = self::address($c);
        if ($address !== null) {
            $body['serviceAddress'] = $address;
        }
        return $body;
    }
    /**
     * @param  array<string, mixed>  $c
     * @return array<string, string|null>|null
     */
    private static function address(array $c): ?array
    {
        $state = strtoupper(trim((string) ($c['state'] ?? '')));
        $states = ['ACT', 'NSW', 'NT', 'QLD', 'SA', 'TAS', 'VIC', 'WA'];
        $long = ['AUSTRALIAN CAPITAL TERRITORY' => 'ACT', 'NEW SOUTH WALES' => 'NSW', 'NORTHERN TERRITORY' => 'NT', 'QUEENSLAND' => 'QLD', 'SOUTH AUSTRALIA' => 'SA', 'TASMANIA' => 'TAS', 'VICTORIA' => 'VIC', 'WESTERN AUSTRALIA' => 'WA'];
        $state = $long[$state] ?? $state;
        $postcode = trim((string) ($c['postcode'] ?? ''));
        $line1 = trim((string) ($c['address1'] ?? ''));
        $suburb = trim((string) ($c['city'] ?? ''));
        if (strtoupper((string) ($c['countrycode'] ?? $c['country'] ?? 'AU')) !== 'AU' || !in_array($state, $states, \true) || !preg_match('/^\d{4}$/', $postcode) || $line1 === '' || $suburb === '') {
            return null;
        }
        return ['line1' => substr($line1, 0, 255), 'line2' => self::nullable($c['address2'] ?? null, 255), 'suburb' => substr($suburb, 0, 128), 'state' => $state, 'postcode' => $postcode];
    }
    private static function nullable(mixed $value, int $max): ?string
    {
        $value = trim((string) $value);
        return $value === '' ? null : substr($value, 0, $max);
    }
}

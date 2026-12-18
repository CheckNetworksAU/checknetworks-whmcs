<?php

declare (strict_types=1);
namespace WHMCS\Module\Server\Checknetworks;

/**
 * The emergency services address a line, trunk number or port needs: made
 * from the G-NAF id the order form's address search found, and the WHMCS
 * client's name and phone. Unlisted in the directory. Made once per service.
 */
final class EmergencyAddresses
{
    public static function forService(\WHMCS\Module\Server\Checknetworks\Service $service, bool $required = \true): ?string
    {
        if (!empty($service->link->data['emergencyAddressId'])) {
            return (string) $service->link->data['emergencyAddressId'];
        }
        $gnaf = $service->field(\WHMCS\Module\Server\Checknetworks\Fields::SERVICE_ADDRESS);
        if ($gnaf === '') {
            if ($required) {
                throw new \WHMCS\Module\Server\Checknetworks\Refused('The order has no address for the emergency services register ("' . \WHMCS\Module\Server\Checknetworks\Fields::SERVICE_ADDRESS . '" field): run the address search on the order form, or enter its G-NAF id.');
            }
            return null;
        }
        $c = is_array($service->params['clientsdetails'] ?? null) ? $service->params['clientsdetails'] : [];
        $company = trim((string) ($c['companyname'] ?? ''));
        $first = trim((string) ($c['firstname'] ?? ''));
        $last = trim((string) ($c['lastname'] ?? ''));
        $contact = trim($first . ' ' . $last);
        $phone = preg_replace('/[^0-9+]/', '', (string) ($c['phonenumberformatted'] ?? $c['phonenumber'] ?? ''));
        $result = $service->api->post('/emergency-addresses', ['label' => substr('WHMCS service ' . $service->id(), 0, 80), 'listing' => ['listCode' => 'UL', 'usageCode' => $company !== '' ? 'B' : 'R'], 'customer' => array_filter(['name1' => substr($company !== '' ? $company : ($last !== '' ? $last : $contact), 0, 40), 'name2' => $company === '' && $first !== '' ? substr($first, 0, 40) : null, 'contactName1' => substr($contact !== '' ? $contact : $company, 0, 40), 'contactNumber' => substr((string) $phone, 0, 20)], fn($v) => $v !== null), 'serviceAddress' => ['gnafPid' => $gnaf]], $service->key('emergency-address'))['result'] ?? [];
        $id = (string) ($result['id'] ?? '');
        if ($id === '') {
            throw new \WHMCS\Module\Server\Checknetworks\ApiError(0, 'no_emergency_address', 'The Check Networks API did not return the emergency address.');
        }
        $service->link->data['emergencyAddressId'] = $id;
        $service->save();
        return $id;
    }
}

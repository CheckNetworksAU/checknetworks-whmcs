<?php

declare (strict_types=1);
namespace WHMCS\Module\Server\Checknetworks\Products;

use WHMCS\Module\Server\Checknetworks\Refused;
/**
 * Every product the module sells, by its Product Type value. Hosted PBX
 * (while frozen), IP transit, Ethernet Access and Mobile Backup are not
 * offered through WHMCS (Jeremy, 30 Nov 2026).
 */
final class Registry
{
    /** @var array<string, class-string<Product>> */
    private const PRODUCTS = ['data' => \WHMCS\Module\Server\Checknetworks\Products\DataService::class, 'enterprise_ethernet' => \WHMCS\Module\Server\Checknetworks\Products\EnterpriseEthernet::class, 'residential_line' => \WHMCS\Module\Server\Checknetworks\Products\ResidentialLine::class, 'sip_trunk' => \WHMCS\Module\Server\Checknetworks\Products\SipTrunk::class, 'number' => \WHMCS\Module\Server\Checknetworks\Products\Number::class, 'port' => \WHMCS\Module\Server\Checknetworks\Products\PortIn::class, 'fax' => \WHMCS\Module\Server\Checknetworks\Products\FaxPlan::class, 'sms_sender' => \WHMCS\Module\Server\Checknetworks\Products\SmsSender::class, 'vpn' => \WHMCS\Module\Server\Checknetworks\Products\VpnUser::class, 'colocation' => \WHMCS\Module\Server\Checknetworks\Products\Colocation::class];
    public static function get(string $key): \WHMCS\Module\Server\Checknetworks\Products\Product
    {
        $class = self::PRODUCTS[$key] ?? null;
        if ($class === null) {
            throw new Refused('Set the product\'s Product Type module setting: "' . $key . '" is not one of ours.');
        }
        return new $class();
    }
    /** @return array<string, string> value => label, for the dropdown */
    public static function choices(): array
    {
        $choices = [];
        foreach (self::PRODUCTS as $key => $class) {
            $choices[$key] = (new $class())->label();
        }
        return $choices;
    }
    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::PRODUCTS);
    }
}

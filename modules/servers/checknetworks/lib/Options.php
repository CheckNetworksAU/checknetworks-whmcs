<?php

declare (strict_types=1);
namespace WHMCS\Module\Server\Checknetworks;

use WHMCS\Module\Server\Checknetworks\Products\Registry;
/**
 * The module settings on a WHMCS product (Module Settings tab), in the order
 * WHMCS numbers them: configoption1 is Product Type, and so on. The order
 * never changes once released: WHMCS stores the values by number.
 *
 * What the customer chooses on the cart (an address, a number) is a custom
 * field on the product instead; see Service::field() and Fields.
 */
final class Options
{
    /** @var list<string> */
    public const NAMES = ['Product Type', 'Plan', 'Connection', 'Static IP', 'IPv6', 'Channels', 'Number Type', 'Site', 'VPN Group'];
    public static function index(string $name): int
    {
        $i = array_search($name, self::NAMES, \true);
        if ($i === \false) {
            throw new \LogicException('No module setting named ' . $name);
        }
        return $i + 1;
    }
    /**
     * WHMCS's ConfigOptions array.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function config(): array
    {
        return ['Product Type' => ['Type' => 'dropdown', 'Options' => Registry::choices(), 'Description' => 'The Check Networks product this WHMCS product sells.'], 'Plan' => ['Type' => 'text', 'Size' => '40', 'Description' => 'NBN and Opticomm: the bandwidth product SKU. Residential Line and SIP trunk: payg or ultimate. ' . 'Fax: bundle or service. Colocation: the sell unit (full, half, ru, ru2, ru4, ru10).'], 'Connection' => ['Type' => 'dropdown', 'Options' => ['pppoe' => 'PPPoE', 'ipoe' => 'IPoE'], 'Default' => 'pppoe', 'Description' => 'NBN and Opticomm: how the customer\'s router signs in.'], 'Static IP' => ['Type' => 'yesno', 'Description' => 'NBN and Opticomm: order a static IPv4 address.'], 'IPv6' => ['Type' => 'yesno', 'Default' => 'on', 'Description' => 'NBN and Opticomm: give the service an IPv6 prefix.'], 'Channels' => ['Type' => 'text', 'Size' => '5', 'Description' => 'SIP trunk on ultimate: the number of channels (1 to 100).'], 'Number Type' => ['Type' => 'dropdown', 'Options' => ['fixed' => 'Geographic', 'local_rate_1300' => '1300', 'toll_free_1800' => '1800', 'mobile' => 'Mobile'], 'Description' => 'Numbers: the kind of number sold.'], 'Site' => ['Type' => 'text', 'Size' => '20', 'Description' => 'Colocation: the site, as GET /colocation/sites names it (e.g. SYD1).'], 'VPN Group' => ['Type' => 'text', 'Size' => '40', 'Description' => 'VPN: the id of the VPN group new users join.']];
    }
}

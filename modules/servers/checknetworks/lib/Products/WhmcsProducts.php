<?php

declare (strict_types=1);
namespace WHMCS\Module\Server\Checknetworks\Products;

use WHMCS\Database\Capsule;
use WHMCS\Module\Server\Checknetworks\Fields;
use WHMCS\Module\Server\Checknetworks\Options;
use WHMCS\Module\Server\Checknetworks\Store;
use WHMCS\Module\Server\Checknetworks\Whmcs;
/**
 * Creates and reprices the WHMCS products the prices page lists, so nobody
 * sets one up by hand: the product, its module settings, its price in the
 * default currency, and the custom fields its order form needs. A product
 * the page made is found again by our SKU (setting pid:<sku>).
 */
final class WhmcsProducts
{
    public function __construct(private readonly Store $store, private readonly Whmcs $whmcs)
    {
    }
    /**
     * @param  array{sku: string, name: string, family: string, product: string, interval: string, options: array<string, string>}  $row
     * @return int the WHMCS product id
     */
    public function save(array $row, string $sell, string $sellSetup, int $groupId): int
    {
        $pid = (int) ($this->store->setting('pid:' . $row['sku'], '0') ?? '0');
        if ($pid > 0 && Capsule::table('tblproducts')->where('id', $pid)->exists()) {
            $this->price($pid, $row['interval'], $sell, $sellSetup);
            return $pid;
        }
        $config = [];
        foreach ($row['options'] as $name => $value) {
            $config['configoption' . Options::index($name)] = $value;
        }
        $result = $this->whmcs->api('AddProduct', ['name' => $row['name'], 'gid' => $groupId, 'type' => 'other', 'paytype' => $row['interval'] === 'once' ? 'onetime' : 'recurring', 'module' => 'checknetworks', 'autosetup' => 'payment', 'tax' => \true, 'pricing' => [$this->currency() => $this->cycles($row['interval'], $sell, $sellSetup)]] + array_filter($config, fn($key) => (int) substr($key, 12) <= 6, \ARRAY_FILTER_USE_KEY));
        $pid = (int) ($result['pid'] ?? 0);
        if ($pid === 0) {
            throw new \RuntimeException('WHMCS did not create ' . $row['name'] . ': ' . ($result['message'] ?? 'no reason given'));
        }
        // AddProduct takes the first six module settings; the rest are set
        // as WHMCS's own product page sets them.
        $rest = array_filter($config, fn($key) => (int) substr($key, 12) > 6, \ARRAY_FILTER_USE_KEY);
        if ($rest !== []) {
            Capsule::table('tblproducts')->where('id', $pid)->update($rest);
        }
        $this->fields($pid, $row['product']);
        $this->store->saveSetting('pid:' . $row['sku'], (string) $pid);
        return $pid;
    }
    private function price(int $pid, string $interval, string $sell, string $sellSetup): void
    {
        $values = $this->cycles($interval, $sell, $sellSetup);
        $currency = $this->currency();
        $existing = Capsule::table('tblpricing')->where('type', 'product')->where('relid', $pid)->where('currency', $currency)->exists();
        if ($existing) {
            Capsule::table('tblpricing')->where('type', 'product')->where('relid', $pid)->where('currency', $currency)->update($values);
        } else {
            Capsule::table('tblpricing')->insert(['type' => 'product', 'relid' => $pid, 'currency' => $currency] + $values);
        }
    }
    /**
     * WHMCS's pricing columns: -1 turns a cycle off.
     *
     * @return array<string, string>
     */
    private function cycles(string $interval, string $sell, string $sellSetup): array
    {
        $off = ['monthly' => '-1', 'quarterly' => '-1', 'semiannually' => '-1', 'annually' => '-1', 'biennially' => '-1', 'triennially' => '-1', 'msetupfee' => '0', 'qsetupfee' => '0', 'ssetupfee' => '0', 'asetupfee' => '0', 'bsetupfee' => '0', 'tsetupfee' => '0'];
        return match ($interval) {
            'annual' => ['annually' => $sell, 'asetupfee' => $sellSetup] + $off,
            // A one-off product is priced in the monthly column (paytype onetime).
            default => ['monthly' => $sell, 'msetupfee' => $sellSetup] + $off,
        };
    }
    private function currency(): int
    {
        return (int) (Capsule::table('tblcurrencies')->where('default', 1)->value('id') ?? 1);
    }
    private function fields(int $pid, string $product): void
    {
        $order = 0;
        foreach (Fields::forProducts()[$product] ?? [] as $field) {
            $exists = Capsule::table('tblcustomfields')->where('type', 'product')->where('relid', $pid)->where('fieldname', $field['name'])->exists();
            if ($exists) {
                continue;
            }
            Capsule::table('tblcustomfields')->insert(['type' => 'product', 'relid' => $pid, 'fieldname' => $field['name'], 'fieldtype' => $field['type'], 'description' => $field['description'], 'fieldoptions' => '', 'regexpr' => '', 'adminonly' => $field['admin'] ? 'on' : '', 'required' => $field['required'] && !$field['admin'] ? 'on' : '', 'showorder' => $field['admin'] ? '' : 'on', 'showinvoice' => '', 'sortorder' => $order++]);
        }
    }
}

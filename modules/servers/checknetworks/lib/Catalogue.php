<?php

declare (strict_types=1);
namespace WHMCS\Module\Server\Checknetworks;

/**
 * Our price list (GET /account/pricing) as WHMCS products: each row the
 * module can sell, with our price beside it and the module settings that
 * order it, taken from the row's own `order` block, so no code is typed.
 */
final class Catalogue
{
    /**
     * One row of the prices page.
     *
     * @return list<array{sku: string, name: string, family: string, product: string, interval: string, buy: ?string, buySetup: ?string, options: array<string, string>}>
     */
    public static function rows(\WHMCS\Module\Server\Checknetworks\Api $api): array
    {
        $products = $api->get('/account/pricing')['result']['products'] ?? [];
        $rows = [];
        foreach (is_array($products) ? $products : [] as $range => $items) {
            foreach (is_array($items) ? $items : [] as $item) {
                $row = is_array($item) ? self::row($item) : null;
                if ($row !== null) {
                    $rows[$row['sku']] = $row;
                }
            }
        }
        uasort($rows, fn($a, $b) => [$a['family'], $a['name']] <=> [$b['family'], $b['name']]);
        return array_values($rows);
    }
    /**
     * @param  array<string, mixed>  $item
     * @return array{sku: string, name: string, family: string, product: string, interval: string, buy: ?string, buySetup: ?string, options: array<string, string>}|null
     */
    private static function row(array $item): ?array
    {
        $family = (string) ($item['family'] ?? '');
        $interval = (string) ($item['billingInterval'] ?? '');
        $sku = (string) ($item['productSku'] ?? '');
        $order = is_array($item['order'] ?? null) ? $item['order'] : null;
        $body = is_array($order['body'] ?? null) ? $order['body'] : [];
        if ($sku === '' || !in_array($interval, ['monthly', 'annual', 'once'], \true)) {
            return null;
        }
        // Only what the module can order: a row with an order block, and
        // Enterprise Ethernet, which is ordered on a quote and linked.
        if ($order === null && $family !== 'enterprise_ethernet') {
            return null;
        }
        $options = match ($family) {
            'nbn', 'opticomm' => ['Product Type' => 'data', 'Plan' => $sku],
            'enterprise_ethernet' => ['Product Type' => 'enterprise_ethernet'],
            'residential_line' => ['Product Type' => 'residential_line', 'Plan' => (string) ($body['plan'] ?? '')],
            'sip_trunk' => ['Product Type' => 'sip_trunk', 'Plan' => (string) ($body['type'] ?? 'payg')],
            'number' => ['Product Type' => 'number', 'Number Type' => (string) ($body['type'] ?? 'fixed')],
            'number_porting' => ($order['path'] ?? '') === '/ports' ? ['Product Type' => 'port'] : null,
            'fax' => ['Product Type' => 'fax', 'Plan' => (string) ($body['kind'] ?? 'service')],
            'sms' => ($order['path'] ?? '') === '/sms/senders' ? ['Product Type' => 'sms_sender'] : null,
            'vpn' => ($order['path'] ?? '') === '/vpn/users' ? ['Product Type' => 'vpn'] : null,
            'colocation' => ['Product Type' => 'colocation', 'Plan' => (string) ($body['sellUnit'] ?? ''), 'Site' => (string) ($body['siteId'] ?? '')],
            default => null,
        };
        if ($options === null) {
            return null;
        }
        return ['sku' => $sku, 'name' => (string) ($item['displayName'] ?? $sku), 'family' => $family, 'product' => $options['Product Type'], 'interval' => $interval, 'buy' => $item['priceOnApplication'] ?? \false ? null : self::money($item['rateExGst'] ?? null), 'buySetup' => self::money($item['setupExGst'] ?? null), 'options' => array_filter($options, fn($v) => $v !== '')];
    }
    private static function money(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : number_format((float) $value, 2, '.', '');
    }
}

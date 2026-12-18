<?php

declare (strict_types=1);
namespace WHMCS\Module\Server\Checknetworks;

use Throwable;
use WHMCS\Database\Capsule;
use WHMCS\Module\Server\Checknetworks\Products\WhmcsProducts;
/**
 * The addon's admin page (Addons > Check Networks): the settings, and the
 * prices page. Our products are listed with what the wholesaler pays beside
 * each and a sell price to fill in; saving creates or reprices the WHMCS
 * products, so nobody sets one up by hand.
 */
final class AdminPage
{
    public function __construct(private readonly \WHMCS\Module\Server\Checknetworks\Store $store, private readonly \WHMCS\Module\Server\Checknetworks\Whmcs $whmcs)
    {
    }
    /**
     * @param  array<string, mixed>  $vars  the addon's variables (modulelink)
     */
    public function render(array $vars): string
    {
        $link = (string) ($vars['modulelink'] ?? 'addonmodules.php?module=checknetworks');
        $notice = '';
        try {
            if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
                if (function_exists('CheckNetworksWhmcs\Vendor\check_token')) {
                    check_token('WHMCS.admin.default');
                }
                $notice = match ((string) ($_POST['cn_action'] ?? '')) {
                    'settings' => $this->saveSettings($_POST),
                    'prices' => $this->savePrices($_POST),
                    'sync' => $this->syncNow(),
                    default => '',
                };
            }
        } catch (Throwable $e) {
            $notice = '<div class="errorbox">' . self::e($e->getMessage()) . '</div>';
        }
        return $notice . $this->settingsForm($link) . $this->pricesForm($link);
    }
    /**
     * @param  array<string, mixed>  $post
     */
    private function saveSettings(array $post): string
    {
        $secret = trim((string) ($post['webhook_secret'] ?? ''));
        if ($secret !== '') {
            $this->store->saveSetting('webhook_secret', $secret);
        }
        foreach ([\WHMCS\Module\Server\Checknetworks\Billing::USAGE_MARKUP, \WHMCS\Module\Server\Checknetworks\Billing::CHARGE_MARKUP] as $name) {
            $this->store->saveSetting($name, number_format((float) ($post[$name] ?? 0), 2, '.', ''));
        }
        return '<div class="successbox">Settings saved.</div>';
    }
    /**
     * @param  array<string, mixed>  $post
     */
    private function savePrices(array $post): string
    {
        $api = $this->api();
        $rows = \WHMCS\Module\Server\Checknetworks\Catalogue::rows($api);
        $products = new WhmcsProducts($this->store, $this->whmcs);
        $group = $this->group();
        $saved = 0;
        foreach ($rows as $row) {
            $sell = trim((string) ($post['sell'][$row['sku']] ?? ''));
            if ($sell === '' || !is_numeric($sell)) {
                continue;
            }
            $setup = trim((string) ($post['setup'][$row['sku']] ?? ''));
            $products->save($row, number_format((float) $sell, 2, '.', ''), number_format(is_numeric($setup) ? (float) $setup : 0, 2, '.', ''), $group);
            $saved++;
        }
        return '<div class="successbox">' . $saved . ' product' . ($saved === 1 ? '' : 's') . ' created or repriced.</div>';
    }
    private function syncNow(): string
    {
        $api = $this->api();
        $events = (new \WHMCS\Module\Server\Checknetworks\Events($this->store, $this->whmcs))->catchUp($api);
        $billed = (new \WHMCS\Module\Server\Checknetworks\Billing($api, $this->store, $this->whmcs))->sync();
        return '<div class="successbox">Read ' . $events . ' events; added ' . $billed['usage'] . ' usage and ' . $billed['charges'] . ' one-off charge lines to invoices.</div>';
    }
    private function settingsForm(string $link): string
    {
        $secretSet = ($this->store->setting('webhook_secret') ?? '') !== '';
        return '<h2>Settings</h2>' . '<form method="post" action="' . self::e($link) . '">' . self::token() . '<input type="hidden" name="cn_action" value="settings">' . '<table class="form" width="100%"><tr><td class="fieldlabel" width="30%">Webhook signing secret</td><td class="fieldarea">' . '<input type="password" name="webhook_secret" class="form-control" autocomplete="off" placeholder="' . ($secretSet ? 'Set: enter a new one to replace it' : 'whsec_…') . '">' . '<p class="help-block">Register <code>https://&lt;your WHMCS&gt;/modules/servers/checknetworks/webhook.php</code> as a webhook endpoint in the Check Networks portal and paste its signing secret here.</p></td></tr>' . '<tr><td class="fieldlabel">Usage markup (%)</td><td class="fieldarea"><input type="number" step="0.01" name="' . \WHMCS\Module\Server\Checknetworks\Billing::USAGE_MARKUP . '" class="form-control" value="' . self::e((string) $this->store->setting(\WHMCS\Module\Server\Checknetworks\Billing::USAGE_MARKUP, '0')) . '">' . '<p class="help-block">Calls, SMS and fax pages are billed at our charge plus this, on the customer\'s next invoice, for each closed month.</p></td></tr>' . '<tr><td class="fieldlabel">One-off charge markup (%)</td><td class="fieldarea"><input type="number" step="0.01" name="' . \WHMCS\Module\Server\Checknetworks\Billing::CHARGE_MARKUP . '" class="form-control" value="' . self::e((string) $this->store->setting(\WHMCS\Module\Server\Checknetworks\Billing::CHARGE_MARKUP, '0')) . '">' . '<p class="help-block">Setup, early termination, appointment and port fees are passed through at our charge plus this.</p></td></tr>' . '</table><p><button type="submit" class="btn btn-primary">Save Settings</button></p></form>' . '<form method="post" action="' . self::e($link) . '">' . self::token() . '<input type="hidden" name="cn_action" value="sync"><p><button type="submit" class="btn btn-default">Sync Events and Charges Now</button> ' . '<span class="help-block" style="display:inline">This runs every day with the WHMCS cron.</span></p></form>';
    }
    private function pricesForm(string $link): string
    {
        try {
            $rows = \WHMCS\Module\Server\Checknetworks\Catalogue::rows($this->api());
        } catch (Throwable $e) {
            return '<h2>Prices</h2><div class="errorbox">Could not read your prices: ' . self::e($e->getMessage()) . ' Add a Check Networks server under System Settings > Servers first.</div>';
        }
        $html = '<h2>Prices</h2><p>What you pay us is beside each product. Enter your sell price, ex GST, and save: ' . 'the WHMCS product is created, or repriced if it already is. Leave a row blank to not sell it.</p>' . '<form method="post" action="' . self::e($link) . '">' . self::token() . '<input type="hidden" name="cn_action" value="prices">' . '<table class="datatable" width="100%"><tr><th>Product</th><th>Charged</th><th>You pay</th><th>You pay to set up</th><th>Sell price</th><th>Sell setup</th><th>WHMCS product</th></tr>';
        foreach ($rows as $row) {
            $pid = (int) ($this->store->setting('pid:' . $row['sku'], '0') ?? '0');
            $current = $pid > 0 ? $this->currentPrice($pid, $row['interval']) : ['', ''];
            $html .= '<tr>' . '<td>' . self::e($row['name']) . '<br><small>' . self::e($row['sku']) . '</small></td>' . '<td>' . self::e(['monthly' => 'Monthly', 'annual' => 'Yearly', 'once' => 'Once'][$row['interval']] ?? $row['interval']) . '</td>' . '<td>' . ($row['buy'] !== null ? '$' . self::e($row['buy']) : 'On application') . '</td>' . '<td>' . ($row['buySetup'] !== null ? '$' . self::e($row['buySetup']) : '—') . '</td>' . '<td><input type="text" size="8" name="sell[' . self::e($row['sku']) . ']" value="' . self::e($current[0]) . '"></td>' . '<td><input type="text" size="8" name="setup[' . self::e($row['sku']) . ']" value="' . self::e($current[1]) . '"></td>' . '<td>' . ($pid > 0 ? '<a href="configproducts.php?action=edit&id=' . $pid . '">#' . $pid . '</a>' : '—') . '</td>' . '</tr>';
        }
        return $html . '</table><p><button type="submit" class="btn btn-primary">Save Prices</button></p></form>';
    }
    /**
     * @return array{0: string, 1: string}
     */
    private function currentPrice(int $pid, string $interval): array
    {
        $row = Capsule::table('tblpricing')->where('type', 'product')->where('relid', $pid)->where('currency', (int) (Capsule::table('tblcurrencies')->where('default', 1)->value('id') ?? 1))->first();
        if ($row === null) {
            return ['', ''];
        }
        return $interval === 'annual' ? [(string) $row->annually, (string) $row->asetupfee] : [(string) $row->monthly, (string) $row->msetupfee];
    }
    private function group(): int
    {
        $id = (int) ($this->store->setting('product_group', '0') ?? '0');
        if ($id > 0 && Capsule::table('tblproductgroups')->where('id', $id)->exists()) {
            return $id;
        }
        $id = (int) Capsule::table('tblproductgroups')->insertGetId(['name' => 'Check Networks', 'slug' => 'check-networks', 'headline' => '', 'tagline' => '', 'orderfrmtpl' => '', 'disabledgateways' => '', 'hidden' => 0, 'order' => 0]);
        $this->store->saveSetting('product_group', (string) $id);
        return $id;
    }
    private function api(): \WHMCS\Module\Server\Checknetworks\Api
    {
        $server = $this->whmcs->serverParams();
        if ($server === null) {
            throw new \WHMCS\Module\Server\Checknetworks\Refused('Add a Check Networks server under System Settings > Servers, with the API client ID as its Username and the secret as its Password.');
        }
        return \WHMCS\Module\Server\Checknetworks\Connection::api($server);
    }
    private static function token(): string
    {
        return function_exists('CheckNetworksWhmcs\Vendor\generate_token') ? (string) generate_token() : '';
    }
    private static function e(string $value): string
    {
        return htmlspecialchars($value, \ENT_QUOTES);
    }
}

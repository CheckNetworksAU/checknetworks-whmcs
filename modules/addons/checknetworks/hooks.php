<?php

/**
 * The addon's hooks: the order form's script, and the daily job on WHMCS's
 * DailyCronJob, which catches up on any Check Networks events the webhook
 * missed (GET /events), then adds each closed month's usage and each new
 * one-off charge to the customer's next invoice.
 */

use WHMCS\Database\Capsule;
use WHMCS\Module\Server\Checknetworks\Billing;
use WHMCS\Module\Server\Checknetworks\Connection;
use WHMCS\Module\Server\Checknetworks\Events;
use WHMCS\Module\Server\Checknetworks\LocalWhmcs;
use WHMCS\Module\Server\Checknetworks\Module;

if (! defined('WHMCS')) {
    exit('This file cannot be accessed directly');
}

require_once __DIR__.'/../../servers/checknetworks/vendor/autoload.php';

/*
 * The order form: on a Check Networks product's Configure page, the address
 * search and number picker (templates/order-form.js), told the product and
 * the ids of its custom fields. order.php answers it.
 */
add_hook('ClientAreaFooterOutput', 1, function ($vars) {
    if (($vars['templatefile'] ?? '') !== 'configureproduct') {
        return '';
    }
    $pid = (int) ($vars['productinfo']['pid'] ?? $vars['pid'] ?? 0);
    try {
        $ours = $pid > 0 && Capsule::table('tblproducts')->where('id', $pid)->where('servertype', 'checknetworks')->exists();
        if (! $ours) {
            return '';
        }
        $fields = Capsule::table('tblcustomfields')->where('type', 'product')->where('relid', $pid)->pluck('id', 'fieldname')->all();
    } catch (Throwable $e) {
        return '';
    }
    $config = [
        'endpoint' => rtrim((string) ($vars['systemurl'] ?? ''), '/').'/modules/servers/checknetworks/order.php',
        'pid' => $pid,
        'fields' => array_map('intval', $fields),
    ];

    return '<script>window.cnOrderForm = '.json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT).';</script>'
        .'<script>'.file_get_contents(__DIR__.'/../../servers/checknetworks/templates/order-form.js').'</script>';
});

add_hook('DailyCronJob', 1, function ($vars) {
    $whmcs = new LocalWhmcs;
    try {
        $server = $whmcs->serverParams();
        if ($server === null) {
            return;
        }
        $api = Connection::api($server);
        $store = Module::store();
        $events = (new Events($store, $whmcs))->catchUp($api);
        $billed = (new Billing($api, $store, $whmcs))->sync();
        $whmcs->log('daily sync read '.$events.' events and added '.$billed['usage'].' usage and '.$billed['charges'].' charge lines');
    } catch (Throwable $e) {
        $whmcs->log('daily sync failed: '.$e->getMessage());
    }
});

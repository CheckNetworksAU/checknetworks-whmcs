<?php

/**
 * Check Networks addon for WHMCS: the companion to the Check Networks
 * provisioning module (modules/servers/checknetworks). It holds what a
 * provisioning module cannot: the prices page that creates and reprices the
 * WHMCS products, the webhook signing secret and markups, and the daily job
 * (hooks.php) that catches up on events and adds usage and one-off charges
 * to customers' invoices.
 *
 * @see https://developers.whmcs.com/addon-modules/
 */

use WHMCS\Module\Server\Checknetworks\AdminPage;
use WHMCS\Module\Server\Checknetworks\LocalWhmcs;
use WHMCS\Module\Server\Checknetworks\Module;
use WHMCS\Module\Server\Checknetworks\Schema;

if (! defined('WHMCS')) {
    exit('This file cannot be accessed directly');
}

require_once __DIR__.'/../../servers/checknetworks/vendor/autoload.php';

function checknetworks_config()
{
    return [
        'name' => 'Check Networks',
        'description' => 'Prices, webhooks and usage billing for the Check Networks provisioning module.',
        'version' => trim((string) @file_get_contents(__DIR__.'/../../servers/checknetworks/VERSION')) ?: '1.0.0',
        'author' => 'Check Networks',
        'fields' => [],
    ];
}

function checknetworks_activate()
{
    try {
        Schema::install();

        return ['status' => 'success', 'description' => 'Check Networks is ready. Open Addons > Check Networks to set your prices.'];
    } catch (Throwable $e) {
        return ['status' => 'error', 'description' => 'Could not create the Check Networks tables: '.$e->getMessage()];
    }
}

/**
 * Keeps the tables: they link WHMCS services to ours, and dropping them would
 * lose every link. Remove them by hand after uninstalling, if wanted.
 */
function checknetworks_deactivate()
{
    return ['status' => 'success', 'description' => 'Deactivated. The Check Networks tables (mod_checknetworks_*) are kept.'];
}

function checknetworks_upgrade($vars)
{
    Schema::install();
}

function checknetworks_output($vars)
{
    echo (new AdminPage(Module::store(), new LocalWhmcs))->render(is_array($vars) ? $vars : []);
}

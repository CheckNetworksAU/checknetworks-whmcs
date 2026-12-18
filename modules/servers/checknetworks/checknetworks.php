<?php

/**
 * Check Networks provisioning module for WHMCS.
 *
 * Sells Check Networks services from the wholesaler's own WHMCS: NBN and
 * Opticomm, Enterprise Ethernet, Residential Lines, SIP trunks, numbers and
 * ports in, fax, SMS senders, VPN and colocation. An order paid in WHMCS
 * orders the service with us; WHMCS's suspend, unsuspend, terminate and
 * change-package do what our portal's buttons do.
 *
 * The functions below are WHMCS's; each hands over to the classes in lib/,
 * which WHMCS loads itself under WHMCS\Module\Server\Checknetworks. The PHP
 * client and its HTTP library are bundled in vendor/, under their own
 * namespace, so they never meet WHMCS's own copy of Guzzle.
 *
 * @see https://developers.whmcs.com/provisioning-modules/
 */

use WHMCS\Module\Server\Checknetworks\Module;
use WHMCS\Module\Server\Checknetworks\Options;

if (! defined('WHMCS')) {
    exit('This file cannot be accessed directly');
}

// The packaged module carries its own vendor/; in this repository's tests
// Composer's autoloader is already loaded.
if (is_file(__DIR__.'/vendor/autoload.php')) {
    require_once __DIR__.'/vendor/autoload.php';
}

function checknetworks_MetaData()
{
    return [
        'DisplayName' => 'Check Networks',
        'APIVersion' => '1.1',
        'RequiresServer' => true,
        'ServiceSingleSignOnLabel' => 'Log In to the Customer Portal',
    ];
}

function checknetworks_ConfigOptions()
{
    return Options::config();
}

function checknetworks_CreateAccount(array $params)
{
    return Module::create($params);
}

function checknetworks_SuspendAccount(array $params)
{
    return Module::suspend($params);
}

function checknetworks_UnsuspendAccount(array $params)
{
    return Module::unsuspend($params);
}

function checknetworks_TerminateAccount(array $params)
{
    return Module::terminate($params);
}

function checknetworks_ChangePackage(array $params)
{
    return Module::changePackage($params);
}

function checknetworks_TestConnection(array $params)
{
    return Module::testConnection($params);
}

function checknetworks_AdminCustomButtonArray($params = null)
{
    return Module::adminButtons(is_array($params) ? $params : null);
}

function checknetworks_AdminServicesTabFields(array $params)
{
    return Module::adminFields($params);
}

function checknetworks_ServiceSingleSignOn(array $params)
{
    return Module::singleSignOn($params);
}

function checknetworks_ClientArea(array $params)
{
    return Module::clientArea($params);
}

// The admin buttons (Module::adminButtons), one function each, as WHMCS
// calls them by name.

function checknetworks_refresh(array $params)
{
    return Module::button('refresh', $params);
}

function checknetworks_diagnostics(array $params)
{
    return Module::button('diagnostics', $params);
}

function checknetworks_kickSession(array $params)
{
    return Module::button('kickSession', $params);
}

function checknetworks_appointmentTimes(array $params)
{
    return Module::button('appointmentTimes', $params);
}

function checknetworks_bookAppointment(array $params)
{
    return Module::button('bookAppointment', $params);
}

function checknetworks_terminateAcceptingCharge(array $params)
{
    return Module::terminate($params, true);
}

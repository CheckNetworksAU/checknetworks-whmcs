<?php

/**
 * The order form's helper (#5734): the script hooks.php puts on a Check
 * Networks product's Configure page calls this to find the customer's
 * address, qualify it, and find and hold a number. It answers JSON.
 *
 * It is open to shoppers who have not logged in, as the order form is, so
 * each WHMCS session is limited to 60 calls in 10 minutes and 3 number holds,
 * a hold is taken only from this site's own pages, and nothing it answers
 * carries a price (OrderForm).
 */

use WHMCS\Database\Capsule;
use WHMCS\Module\Server\Checknetworks\ApiError;
use WHMCS\Module\Server\Checknetworks\Connection;
use WHMCS\Module\Server\Checknetworks\LocalWhmcs;
use WHMCS\Module\Server\Checknetworks\Options;
use WHMCS\Module\Server\Checknetworks\OrderForm;
use WHMCS\Module\Server\Checknetworks\Refused;

define('CLIENTAREA', true);
require __DIR__.'/../../../init.php';
if (is_file(__DIR__.'/vendor/autoload.php')) {
    require_once __DIR__.'/vendor/autoload.php';
}

header('Content-Type: application/json');
header('Cache-Control: no-store');

function checknetworks_order_answer(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body);
    exit;
}

$now = time();
$calls = array_filter((array) ($_SESSION['cn_order_calls'] ?? []), fn ($t) => is_int($t) && $t > $now - 600);
if (count($calls) >= 60) {
    checknetworks_order_answer(429, ['error' => 'Too many lookups. Wait a few minutes and try again.']);
}
$calls[] = $now;
$_SESSION['cn_order_calls'] = array_values($calls);

// The product being configured, which must be one of ours: its Plan and
// Number Type are read from it, never taken from the browser.
$pid = (int) ($_REQUEST['pid'] ?? 0);
$product = $pid > 0 ? Capsule::table('tblproducts')->where('id', $pid)->where('servertype', 'checknetworks')->first() : null;
if ($product === null) {
    checknetworks_order_answer(404, ['error' => 'Not a Check Networks product.']);
}
$option = fn (string $name) => trim((string) ($product->{'configoption'.Options::index($name)} ?? ''));

$server = (new LocalWhmcs)->serverParams();
if ($server === null) {
    checknetworks_order_answer(503, ['error' => 'Ordering is not set up yet.']);
}

try {
    $form = new OrderForm(Connection::api($server));
    $action = (string) ($_REQUEST['action'] ?? '');

    switch ($action) {
        case 'addresses':
            checknetworks_order_answer(200, ['results' => $form->addresses((string) ($_GET['q'] ?? ''))]);

        case 'qualify':
            $locId = $form->location(
                isset($_GET['gnaf']) ? (string) $_GET['gnaf'] : null,
                isset($_GET['loc']) ? (string) $_GET['loc'] : null,
            );
            if ($locId === null) {
                checknetworks_order_answer(200, ['locId' => null, 'serviceable' => false, 'plans' => [], 'planAvailable' => null]);
            }
            $cache = (array) ($_SESSION['cn_order_sq'] ?? []);
            if (! isset($cache[$locId]) || ($cache[$locId]['at'] ?? 0) < $now - 3600) {
                $cache[$locId] = ['at' => $now, 'answer' => $form->qualify($locId, $option('Plan') ?: null)];
                $_SESSION['cn_order_sq'] = array_slice($cache, -10, null, true);
            }
            checknetworks_order_answer(200, ['locId' => $locId] + $cache[$locId]['answer']);

        case 'numbers':
            checknetworks_order_answer(200, ['results' => $form->numbers($option('Number Type') ?: 'fixed', isset($_GET['area']) ? (string) $_GET['area'] : null)]);

        case 'hold':
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
                checknetworks_order_answer(405, ['error' => 'POST only.']);
            }
            $from = parse_url((string) ($_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_HOST);
            if (! is_string($from) || strcasecmp($from, (string) parse_url('http://'.($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST)) !== 0) {
                checknetworks_order_answer(403, ['error' => 'Hold a number from the order form.']);
            }
            $holds = (int) ($_SESSION['cn_order_holds'] ?? 0);
            if ($holds >= 3) {
                checknetworks_order_answer(429, ['error' => 'You have held three numbers already. Order one of them, or contact us.']);
            }
            $held = $form->hold((string) ($_POST['number'] ?? ''));
            $_SESSION['cn_order_holds'] = $holds + 1;
            checknetworks_order_answer(200, $held);

        default:
            checknetworks_order_answer(400, ['error' => 'Unknown action.']);
    }
} catch (Refused $e) {
    checknetworks_order_answer(422, ['error' => $e->getMessage()]);
} catch (ApiError $e) {
    checknetworks_order_answer($e->status === 409 ? 409 : 502, ['error' => $e->status === 409 ? 'That number has just been taken. Choose another.' : 'The lookup failed. Try again.']);
} catch (Throwable $e) {
    (new LocalWhmcs)->log('order form lookup failed: '.$e->getMessage());
    checknetworks_order_answer(500, ['error' => 'The lookup failed. Try again.']);
}

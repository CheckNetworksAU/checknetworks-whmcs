<?php

/**
 * Check Networks webhook receiver.
 *
 * Register https://<your WHMCS>/modules/servers/checknetworks/webhook.php as
 * a webhook endpoint in the Check Networks portal, and paste its signing
 * secret into the Check Networks addon's settings. Each delivery's
 * X-CN-Signature is checked with the PHP client's verifier before anything
 * is read; a bad one is refused with 400 and never acted on.
 *
 * Answers 2xx quickly: our deliveries retry on 5xx and timeouts.
 */

use CheckNetworks\Webhook;
use CheckNetworks\WebhookException;
use WHMCS\Module\Server\Checknetworks\Events;
use WHMCS\Module\Server\Checknetworks\LocalWhmcs;
use WHMCS\Module\Server\Checknetworks\Module;

require_once __DIR__.'/../../../init.php';
require_once __DIR__.'/vendor/autoload.php';

header('Content-Type: application/json');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo '{"error":"POST only"}';
    exit;
}

$secret = (string) Module::store()->setting('webhook_secret', '');
if ($secret === '') {
    // Not set up yet: 503 so our deliveries retry once it is.
    http_response_code(503);
    echo '{"error":"Set the webhook signing secret in the Check Networks addon."}';
    exit;
}

$body = (string) file_get_contents('php://input');
try {
    $event = Webhook::verify($body, $_SERVER['HTTP_X_CN_SIGNATURE'] ?? null, $secret);
} catch (WebhookException $e) {
    http_response_code(400);
    echo json_encode(['error' => $e->reason]);
    exit;
}

try {
    $done = (new Events(Module::store(), new LocalWhmcs))->handle(
        $event->eventId,
        $event->eventType,
        is_array($event->data) ? $event->data : [],
        (bool) $event->test,
    );
    Module::store()->saveSetting('last_event_id', $event->eventId);
    echo json_encode(['received' => true, 'result' => $done]);
} catch (Throwable $e) {
    logActivity('Check Networks: webhook '.$event->eventType.' failed: '.$e->getMessage());
    http_response_code(500);
    echo '{"error":"failed"}';
}

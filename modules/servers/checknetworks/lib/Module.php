<?php

declare (strict_types=1);
namespace WHMCS\Module\Server\Checknetworks;

use Throwable;
use WHMCS\Module\Server\Checknetworks\Products\Product;
use WHMCS\Module\Server\Checknetworks\Products\Registry;
/**
 * What checknetworks.php's WHMCS functions call. Each turns the WHMCS module
 * parameters into a Service, runs the product's action, logs the call to
 * WHMCS's module log, and answers as WHMCS expects: 'success' or the reason.
 */
final class Module
{
    private static ?\WHMCS\Module\Server\Checknetworks\Store $store = null;
    public static function useStore(\WHMCS\Module\Server\Checknetworks\Store $store): void
    {
        self::$store = $store;
    }
    public static function store(): \WHMCS\Module\Server\Checknetworks\Store
    {
        if (self::$store === null) {
            \WHMCS\Module\Server\Checknetworks\Schema::install();
            self::$store = new \WHMCS\Module\Server\Checknetworks\CapsuleStore();
        }
        return self::$store;
    }
    /**
     * @param  array<string, mixed>  $params
     */
    public static function service(array $params): \WHMCS\Module\Server\Checknetworks\Service
    {
        $store = self::store();
        $id = (int) ($params['serviceid'] ?? 0);
        $product = (string) ($params['configoption' . \WHMCS\Module\Server\Checknetworks\Options::index('Product Type')] ?? '');
        $link = $store->link($id) ?? new \WHMCS\Module\Server\Checknetworks\ServiceLink($id, $product);
        if ($product !== '' && $link->product !== $product && $link->ref === null) {
            $link->product = $product;
        }
        return new \WHMCS\Module\Server\Checknetworks\Service($params, $link, \WHMCS\Module\Server\Checknetworks\Connection::api($params), $store);
    }
    public static function product(\WHMCS\Module\Server\Checknetworks\Service $service): Product
    {
        return Registry::get($service->link->product);
    }
    /**
     * Runs one action and answers 'success' or the reason it failed.
     *
     * @param  array<string, mixed>  $params
     * @param  callable(Service, Product): (string|null|void)  $action
     */
    public static function run(string $name, array $params, callable $action): string
    {
        try {
            $service = self::service($params);
            $result = $action($service, self::product($service));
            self::log($name, $params, $service->api->sent ?? [], 'success');
            return is_string($result) ? $result : 'success';
        } catch (\WHMCS\Module\Server\Checknetworks\Refused|\WHMCS\Module\Server\Checknetworks\ApiError $e) {
            self::log($name, $params, $e->getMessage(), $e instanceof \WHMCS\Module\Server\Checknetworks\ApiError ? $e->error : []);
            return $e->getMessage();
        } catch (Throwable $e) {
            self::log($name, $params, $e->getMessage(), $e->getTraceAsString());
            return 'The Check Networks module failed: ' . $e->getMessage();
        }
    }
    /**
     * @param  array<string, mixed>  $params
     */
    public static function create(array $params): string
    {
        return self::run('CreateAccount', $params, function (\WHMCS\Module\Server\Checknetworks\Service $service, Product $product): ?string {
            if ($service->link->ref !== null || $service->link->orderId !== null) {
                // Already ordered: a second Create would order twice. Read
                // where it is instead.
                $product->status($service);
                return null;
            }
            $product->create($service);
            return null;
        });
    }
    /**
     * @param  array<string, mixed>  $params
     */
    public static function suspend(array $params): string
    {
        return self::run('SuspendAccount', $params, fn(\WHMCS\Module\Server\Checknetworks\Service $s, Product $p) => $p->suspend($s, (string) ($params['suspendreason'] ?? '')));
    }
    /**
     * @param  array<string, mixed>  $params
     */
    public static function unsuspend(array $params): string
    {
        return self::run('UnsuspendAccount', $params, fn(\WHMCS\Module\Server\Checknetworks\Service $s, Product $p) => $p->unsuspend($s));
    }
    /**
     * Cancels the service. Where cancelling raises an early termination
     * charge it stops and names it, so the admin sees it first: the admin
     * button "Terminate, Accepting Charge" then cancels it, and the charge
     * comes through to the customer's invoice with the other one-off charges.
     * A cron termination of an overdue service stops at the same place.
     *
     * @param  array<string, mixed>  $params
     */
    public static function terminate(array $params, bool $acknowledge = \false): string
    {
        return self::run($acknowledge ? 'TerminateAcceptingCharge' : 'TerminateAccount', $params, function (\WHMCS\Module\Server\Checknetworks\Service $service, Product $product) use ($acknowledge): ?string {
            if (!$acknowledge) {
                $charge = $product->cancelCharge($service);
                if ($charge !== null) {
                    return self::chargeMessage($charge);
                }
            }
            try {
                $product->terminate($service, $acknowledge);
            } catch (\WHMCS\Module\Server\Checknetworks\ApiError $e) {
                $charge = $e->chargeToAcknowledge();
                if ($charge !== null) {
                    return self::chargeMessage($charge);
                }
                throw $e;
            }
            return null;
        });
    }
    /**
     * @param  array<string, mixed>  $params
     */
    public static function changePackage(array $params): string
    {
        return self::run('ChangePackage', $params, fn(\WHMCS\Module\Server\Checknetworks\Service $s, Product $p) => $p->changePackage($s));
    }
    /**
     * A product's admin button.
     *
     * @param  array<string, mixed>  $params
     */
    public static function button(string $method, array $params): string
    {
        return self::run($method, $params, function (\WHMCS\Module\Server\Checknetworks\Service $service, Product $product) use ($method): ?string {
            if (!in_array($method, $product->adminButtons(), \true) || !method_exists($product, $method)) {
                throw new \WHMCS\Module\Server\Checknetworks\Refused('That action is not offered for ' . $product->label() . '.');
            }
            return $product->{$method}($service);
        });
    }
    /**
     * Every product's admin buttons, plus the charge-accepting terminate.
     * WHMCS asks for them without a service, so all are listed; a button a
     * product doesn't offer answers that it isn't offered.
     *
     * @return array<string, string>
     */
    public static function adminButtons(?array $params = null): array
    {
        $buttons = [];
        $keys = $params !== null && !empty($params['configoption1']) ? [(string) $params['configoption1']] : Registry::keys();
        foreach ($keys as $key) {
            try {
                foreach (Registry::get($key)->adminButtons() as $label => $method) {
                    $buttons[$label] = $method;
                }
            } catch (\WHMCS\Module\Server\Checknetworks\Refused) {
            }
        }
        $buttons['Terminate, Accepting Charge'] = 'terminateAcceptingCharge';
        return $buttons;
    }
    /**
     * @param  array<string, mixed>  $params
     */
    public static function testConnection(array $params): array
    {
        try {
            $api = \WHMCS\Module\Server\Checknetworks\Connection::api($params);
            $ping = $api->get('/ping')['result'] ?? [];
            $granted = is_array($ping['scopes'] ?? null) ? $ping['scopes'] : $api->grantedScopes();
            $missing = array_values(array_diff(\WHMCS\Module\Server\Checknetworks\Connection::SCOPES, $granted));
            if ($missing !== []) {
                return ['success' => \true, 'error' => 'Connected to the ' . ($ping['environment'] ?? 'Check Networks') . ' platform. The key lacks ' . implode(', ', $missing) . ': the products that need them will refuse.'];
            }
            return ['success' => \true, 'error' => ''];
        } catch (Throwable $e) {
            self::log('TestConnection', $params, $e->getMessage(), '');
            return ['success' => \false, 'error' => $e->getMessage()];
        }
    }
    /**
     * Our end-user portal, signed in as the WHMCS client's first login there.
     * The link is minted on click and lives 300 seconds.
     *
     * @param  array<string, mixed>  $params
     * @return array{success: bool, redirectTo?: string, errorMsg?: string}
     */
    public static function singleSignOn(array $params): array
    {
        try {
            $service = self::service($params);
            $endUser = \WHMCS\Module\Server\Checknetworks\EndUsers::forService($service);
            $logins = $service->api->get('/end-users/' . rawurlencode($endUser) . '/logins')['result']['logins'] ?? [];
            $login = is_array($logins) ? $logins[0]['id'] ?? null : null;
            if (!is_string($login)) {
                return ['success' => \false, 'errorMsg' => 'This customer has no login to the portal yet: invite them from the Check Networks portal.'];
            }
            $session = $service->api->post('/end-users/' . rawurlencode($endUser) . '/portal-sessions', array_filter(['portalUser' => $login, 'landing' => 'dashboard']))['result'] ?? [];
            return isset($session['url']) ? ['success' => \true, 'redirectTo' => (string) $session['url']] : ['success' => \false, 'errorMsg' => 'The portal did not return a sign-in link.'];
        } catch (Throwable $e) {
            self::log('ServiceSingleSignOn', $params, $e->getMessage(), '');
            return ['success' => \false, 'errorMsg' => $e->getMessage()];
        }
    }
    /**
     * @param  array<string, mixed>  $params
     * @return array<string, string>
     */
    public static function adminFields(array $params): array
    {
        try {
            $service = self::service($params);
            $fields = self::product($service)->adminFields($service);
            $fields['Check Networks State'] = ucfirst($service->link->state);
            return array_map(fn(string $v) => htmlspecialchars($v, \ENT_QUOTES), $fields);
        } catch (Throwable $e) {
            return ['Check Networks' => htmlspecialchars($e->getMessage(), \ENT_QUOTES)];
        }
    }
    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public static function clientArea(array $params): array
    {
        try {
            $service = self::service($params);
            $product = self::product($service);
            $status = [];
            try {
                $status = $product->status($service);
            } catch (\WHMCS\Module\Server\Checknetworks\ApiError) {
                // Show what is held when the API cannot be reached.
            }
            return ['tabOverviewModuleOutputTemplate' => 'templates/overview.tpl', 'templateVariables' => ['cnProduct' => $product->label(), 'cnState' => $service->link->state, 'cnRef' => $service->link->ref, 'cnOrder' => $service->link->orderId, 'cnCredentials' => $product->credentials($service), 'cnStatus' => $status, 'cnAppointments' => $service->link->data['timeslots'] ?? null]];
        } catch (Throwable $e) {
            return ['tabOverviewModuleOutputTemplate' => 'templates/error.tpl', 'templateVariables' => ['cnError' => $e->getMessage()]];
        }
    }
    private static function chargeMessage(string $charge): string
    {
        return 'Cancelling now raises an early termination charge of $' . $charge . ' inc GST, passed through to the customer\'s invoice. ' . 'To go ahead, use the "Terminate, Accepting Charge" button.';
    }
    /**
     * @param  array<string, mixed>  $params
     */
    private static function log(string $action, array $params, mixed $response, mixed $processed): void
    {
        if (!function_exists('CheckNetworksWhmcs\Vendor\logModuleCall')) {
            return;
        }
        $request = $params;
        unset($request['serverpassword'], $request['password'], $request['model']);
        logModuleCall('checknetworks', $action, $request, $response, $processed, array_filter([(string) ($params['serverpassword'] ?? ''), (string) ($params['password'] ?? '')]));
    }
}

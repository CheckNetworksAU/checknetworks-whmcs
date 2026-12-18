<?php

declare (strict_types=1);
namespace WHMCS\Module\Server\Checknetworks;

/**
 * One WHMCS service as a product class sees it: the module parameters, its
 * link to our service, the API, and the WHMCS settings for the product.
 */
final class Service
{
    /**
     * @param  array<string, mixed>  $params  WHMCS module parameters
     */
    public function __construct(public readonly array $params, public readonly \WHMCS\Module\Server\Checknetworks\ServiceLink $link, public readonly \WHMCS\Module\Server\Checknetworks\Api $api, public readonly \WHMCS\Module\Server\Checknetworks\Store $store)
    {
    }
    public function id(): int
    {
        return (int) ($this->params['serviceid'] ?? 0);
    }
    public function clientId(): int
    {
        return (int) ($this->params['userid'] ?? 0);
    }
    /**
     * A module setting on the WHMCS product, by its ConfigOptions name.
     */
    public function option(string $name): string
    {
        $index = \WHMCS\Module\Server\Checknetworks\Options::index($name);
        return trim((string) ($this->params['configoption' . $index] ?? ''));
    }
    /**
     * What the customer chose or typed when ordering: a custom field or a
     * configurable option on the WHMCS product, by its name.
     */
    public function field(string $name): string
    {
        foreach (['customfields', 'configoptions'] as $bag) {
            $values = $this->params[$bag] ?? [];
            if (is_array($values) && isset($values[$name]) && trim((string) $values[$name]) !== '') {
                return trim((string) $values[$name]);
            }
        }
        return '';
    }
    /** Our externalRef for this service: the WHMCS service id, as #5743 looks it up. */
    public function externalRef(): string
    {
        return 'whmcs-' . $this->id();
    }
    /** An Idempotency-Key made from the service and the action, so a retry never acts twice. */
    public function key(string $action, string ...$parts): string
    {
        return implode(':', ['whmcs', $this->id(), $action, ...$parts]);
    }
    public function save(): void
    {
        $this->store->saveLink($this->link);
    }
}

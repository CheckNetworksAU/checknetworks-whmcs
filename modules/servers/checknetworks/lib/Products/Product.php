<?php

declare (strict_types=1);
namespace WHMCS\Module\Server\Checknetworks\Products;

use WHMCS\Module\Server\Checknetworks\Refused;
use WHMCS\Module\Server\Checknetworks\Service;
/**
 * One of our products as WHMCS drives it. Each WHMCS action maps to one
 * call; an action we don't offer for the product throws Refused with the
 * reason, which WHMCS shows the admin.
 */
abstract class Product
{
    /** The value of the Product Type setting, e.g. `data`. */
    abstract public function key(): string;
    abstract public function label(): string;
    /**
     * Orders it with us. Sets the link's ref, orderId and state.
     */
    abstract public function create(Service $service): void;
    /**
     * Reads our service and the order behind it, for the status shown in
     * WHMCS and to move the link on.
     *
     * @return array<string, mixed>
     */
    abstract public function status(Service $service): array;
    abstract public function terminate(Service $service, bool $acknowledgeCharge): void;
    /**
     * The early termination charge cancelling now would raise, as "123.45",
     * or null when there is none.
     */
    public function cancelCharge(Service $service): ?string
    {
        return null;
    }
    public function suspend(Service $service, string $reason): void
    {
        throw new Refused($this->label() . ' services are not suspended by us: only Check Networks can suspend one.');
    }
    public function unsuspend(Service $service): void
    {
        throw new Refused($this->label() . ' services are not suspended by us, so there is nothing to resume.');
    }
    public function changePackage(Service $service): void
    {
        throw new Refused($this->label() . ' services have no plan to change.');
    }
    /**
     * Label => value rows for the admin's service page.
     *
     * @return array<string, string>
     */
    public function adminFields(Service $service): array
    {
        return [];
    }
    /**
     * Admin buttons: label => method name on this class, taking Service.
     * Every product has Refresh: the webhook receiver runs it too.
     *
     * @return array<string, string>
     */
    public function adminButtons(): array
    {
        return ['Refresh' => 'refresh'];
    }
    /** Reads the service again and moves the link on. */
    public function refresh(Service $service): string
    {
        $this->status($service);
        return 'success';
    }
    /**
     * Credentials the customer may see in the client area, label => value.
     *
     * @return array<string, string>
     */
    public function credentials(Service $service): array
    {
        return [];
    }
    protected function requireRef(Service $service): string
    {
        $ref = $service->link->ref;
        if ($ref === null || $ref === '') {
            throw new Refused('This service has no Check Networks reference yet: its order is still being processed.');
        }
        return $ref;
    }
    protected static function money(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        return number_format((float) $value, 2, '.', '');
    }
}

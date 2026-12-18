<?php

declare (strict_types=1);
namespace WHMCS\Module\Server\Checknetworks;

/**
 * The module's own records in the WHMCS database. CapsuleStore is the real
 * one; the tests use an in-memory copy.
 */
interface Store
{
    public function link(int $serviceId): ?\WHMCS\Module\Server\Checknetworks\ServiceLink;
    public function linkByRef(string $product, string $ref): ?\WHMCS\Module\Server\Checknetworks\ServiceLink;
    public function linkByOrder(string $orderId): ?\WHMCS\Module\Server\Checknetworks\ServiceLink;
    public function saveLink(\WHMCS\Module\Server\Checknetworks\ServiceLink $link): void;
    /**
     * Records a webhook event as handled. False when it was already: our
     * deliveries repeat, and an event is acted on once.
     */
    public function claimEvent(string $eventId): bool;
    /** Undoes a claim when handling failed, so the retry is acted on. */
    public function releaseEvent(string $eventId): void;
    /**
     * Records that a charge or usage period became a WHMCS billable item.
     * False when it already had, so nothing is billed twice.
     */
    public function claimCharge(string $key, int $serviceId, string $amount): bool;
    public function chargeBilled(string $key, int $billableItemId): void;
    /** Our charge already billed under keys starting with $prefix, as "12.34". */
    public function billedSoFar(string $prefix): string;
    public function releaseCharge(string $key): void;
    public function setting(string $name, ?string $default = null): ?string;
    public function saveSetting(string $name, string $value): void;
}

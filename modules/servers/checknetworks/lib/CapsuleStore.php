<?php

declare (strict_types=1);
namespace WHMCS\Module\Server\Checknetworks;

use CheckNetworksWhmcs\Vendor\Illuminate\Database\QueryException;
use WHMCS\Database\Capsule;
/**
 * The Store in WHMCS's own database, through Capsule. The tables are made by
 * Schema::install(), which the addon module runs when it is activated and
 * the server module runs the first time it needs them.
 */
final class CapsuleStore implements \WHMCS\Module\Server\Checknetworks\Store
{
    public function link(int $serviceId): ?\WHMCS\Module\Server\Checknetworks\ServiceLink
    {
        return $this->toLink(Capsule::table(\WHMCS\Module\Server\Checknetworks\Schema::SERVICES)->where('service_id', $serviceId)->first());
    }
    public function linkByRef(string $product, string $ref): ?\WHMCS\Module\Server\Checknetworks\ServiceLink
    {
        return $this->toLink(Capsule::table(\WHMCS\Module\Server\Checknetworks\Schema::SERVICES)->where('product', $product)->where('ref', $ref)->first());
    }
    public function linkByOrder(string $orderId): ?\WHMCS\Module\Server\Checknetworks\ServiceLink
    {
        return $this->toLink(Capsule::table(\WHMCS\Module\Server\Checknetworks\Schema::SERVICES)->where('order_id', $orderId)->first());
    }
    public function saveLink(\WHMCS\Module\Server\Checknetworks\ServiceLink $link): void
    {
        $now = date('Y-m-d H:i:s');
        Capsule::table(\WHMCS\Module\Server\Checknetworks\Schema::SERVICES)->updateOrInsert(['service_id' => $link->serviceId], ['product' => $link->product, 'ref' => $link->ref, 'order_id' => $link->orderId, 'end_user' => $link->endUser, 'state' => $link->state, 'data' => json_encode($link->data, \JSON_THROW_ON_ERROR), 'updated_at' => $now]);
    }
    public function claimEvent(string $eventId): bool
    {
        try {
            Capsule::table(\WHMCS\Module\Server\Checknetworks\Schema::EVENTS)->insert(['event_id' => $eventId, 'received_at' => date('Y-m-d H:i:s')]);
            return \true;
        } catch (QueryException) {
            return \false;
        }
    }
    public function releaseEvent(string $eventId): void
    {
        Capsule::table(\WHMCS\Module\Server\Checknetworks\Schema::EVENTS)->where('event_id', $eventId)->delete();
    }
    public function claimCharge(string $key, int $serviceId, string $amount): bool
    {
        try {
            Capsule::table(\WHMCS\Module\Server\Checknetworks\Schema::CHARGES)->insert(['charge_key' => $key, 'service_id' => $serviceId, 'amount' => $amount, 'billable_item_id' => null, 'created_at' => date('Y-m-d H:i:s')]);
            return \true;
        } catch (QueryException) {
            return \false;
        }
    }
    public function chargeBilled(string $key, int $billableItemId): void
    {
        Capsule::table(\WHMCS\Module\Server\Checknetworks\Schema::CHARGES)->where('charge_key', $key)->update(['billable_item_id' => $billableItemId]);
    }
    public function billedSoFar(string $prefix): string
    {
        $sum = Capsule::table(\WHMCS\Module\Server\Checknetworks\Schema::CHARGES)->where('charge_key', 'like', str_replace(['%', '_'], ['\%', '\_'], $prefix) . '%')->sum('amount');
        return number_format((float) $sum, 2, '.', '');
    }
    public function releaseCharge(string $key): void
    {
        Capsule::table(\WHMCS\Module\Server\Checknetworks\Schema::CHARGES)->where('charge_key', $key)->whereNull('billable_item_id')->delete();
    }
    public function setting(string $name, ?string $default = null): ?string
    {
        $value = Capsule::table(\WHMCS\Module\Server\Checknetworks\Schema::SETTINGS)->where('name', $name)->value('value');
        return is_string($value) ? $value : $default;
    }
    public function saveSetting(string $name, string $value): void
    {
        Capsule::table(\WHMCS\Module\Server\Checknetworks\Schema::SETTINGS)->updateOrInsert(['name' => $name], ['value' => $value]);
    }
    private function toLink(?object $row): ?\WHMCS\Module\Server\Checknetworks\ServiceLink
    {
        if ($row === null) {
            return null;
        }
        $data = json_decode((string) ($row->data ?? '[]'), \true);
        return new \WHMCS\Module\Server\Checknetworks\ServiceLink((int) $row->service_id, (string) $row->product, $row->ref !== null ? (string) $row->ref : null, $row->order_id !== null ? (string) $row->order_id : null, $row->end_user !== null ? (string) $row->end_user : null, (string) $row->state, is_array($data) ? $data : []);
    }
}

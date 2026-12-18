<?php

declare (strict_types=1);
namespace WHMCS\Module\Server\Checknetworks;

use CheckNetworksWhmcs\Vendor\Illuminate\Database\Schema\Blueprint;
use WHMCS\Database\Capsule;
/**
 * The module's tables. Made once, idempotently: the addon module's activate
 * calls install(), and so does the server module before its first write, so
 * a wholesaler who never activates the addon still has them.
 */
final class Schema
{
    public const SERVICES = 'mod_checknetworks_services';
    public const EVENTS = 'mod_checknetworks_events';
    public const CHARGES = 'mod_checknetworks_charges';
    public const SETTINGS = 'mod_checknetworks_settings';
    private static bool $checked = \false;
    public static function install(): void
    {
        if (self::$checked) {
            return;
        }
        $schema = Capsule::schema();
        if (!$schema->hasTable(self::SERVICES)) {
            $schema->create(self::SERVICES, function (Blueprint $t): void {
                $t->unsignedInteger('service_id')->primary();
                $t->string('product', 32);
                $t->string('ref', 128)->nullable();
                $t->string('order_id', 64)->nullable()->index();
                $t->string('end_user', 64)->nullable();
                $t->string('state', 32);
                $t->text('data')->nullable();
                $t->timestamp('updated_at')->nullable();
                $t->index(['product', 'ref']);
            });
        }
        if (!$schema->hasTable(self::EVENTS)) {
            $schema->create(self::EVENTS, function (Blueprint $t): void {
                $t->string('event_id', 64)->primary();
                $t->timestamp('received_at')->nullable()->index();
            });
        }
        if (!$schema->hasTable(self::CHARGES)) {
            $schema->create(self::CHARGES, function (Blueprint $t): void {
                $t->string('charge_key', 191)->primary();
                $t->unsignedInteger('service_id')->index();
                $t->decimal('amount', 12, 2);
                $t->unsignedInteger('billable_item_id')->nullable();
                $t->timestamp('created_at')->nullable();
            });
        }
        if (!$schema->hasTable(self::SETTINGS)) {
            $schema->create(self::SETTINGS, function (Blueprint $t): void {
                $t->string('name', 64)->primary();
                $t->text('value')->nullable();
            });
        }
        self::$checked = \true;
    }
}

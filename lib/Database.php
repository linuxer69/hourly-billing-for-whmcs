<?php
/**
 * Database operations for the Hourly Billing module.
 *
 * @package HourlyBilling
 */

namespace HourlyBilling;

use WHMCS\Database\Capsule;

if (!defined("WHMCS")) {
    die("This file cannot be accessed directly");
}

class Database
{
    /**
     * Table that stores per-product hourly rates and enable flag.
     */
    const TABLE_RATES = 'mod_hourly_billing_rates';

    /**
     * Table that tracks each hourly service state (suspension time, totals).
     */
    const TABLE_SERVICES = 'mod_hourly_billing_services';

    /**
     * Action log table.
     */
    const TABLE_LOGS = 'mod_hourly_billing_logs';

    /**
     * Meta key/value table (e.g. last cron run).
     */
    const TABLE_META = 'mod_hourly_billing_meta';

    /**
     * Create all required tables on activation.
     */
    public static function install()
    {
        $schema = Capsule::schema();

        if (!$schema->hasTable(self::TABLE_RATES)) {
            $schema->create(self::TABLE_RATES, function ($table) {
                $table->integer('product_id')->primary();
                $table->decimal('hourly_rate', 12, 4)->default(0);
                $table->tinyInteger('enabled')->default(0);
                $table->timestamps();
            });
        }

        if (!$schema->hasTable(self::TABLE_SERVICES)) {
            $schema->create(self::TABLE_SERVICES, function ($table) {
                $table->integer('service_id')->primary();
                $table->integer('client_id')->index();
                $table->integer('product_id')->index();
                $table->decimal('hourly_rate', 12, 4)->default(0);
                $table->decimal('total_charged', 14, 4)->default(0);
                $table->dateTime('last_charged_at')->nullable();
                $table->dateTime('suspended_at')->nullable();
                $table->tinyInteger('low_balance_warned')->default(0);
                $table->timestamps();
            });
        }

        if (!$schema->hasTable(self::TABLE_LOGS)) {
            $schema->create(self::TABLE_LOGS, function ($table) {
                $table->increments('id');
                $table->integer('service_id')->index();
                $table->string('action', 64);
                $table->decimal('amount', 14, 4)->nullable();
                $table->text('details')->nullable();
                $table->dateTime('created_at')->index();
            });
        }

        if (!$schema->hasTable(self::TABLE_META)) {
            $schema->create(self::TABLE_META, function ($table) {
                $table->string('meta_key', 64)->primary();
                $table->text('meta_value')->nullable();
            });
        }
    }

    /* ------------------------------------------------------------------ */
    /* Product rates                                                      */
    /* ------------------------------------------------------------------ */

    /**
     * Save (insert or update) a product's hourly rate.
     */
    public static function saveProductRate($productId, $rate, $enabled)
    {
        Capsule::table(self::TABLE_RATES)->updateOrInsert(
            ['product_id' => $productId],
            [
                'hourly_rate' => $rate,
                'enabled'     => $enabled,
                'updated_at'  => date('Y-m-d H:i:s'),
                'created_at'  => date('Y-m-d H:i:s'),
            ]
        );
    }

    /**
     * Get hourly rate config for a single product. Returns null if none.
     */
    public static function getProductRate($productId)
    {
        $row = Capsule::table(self::TABLE_RATES)
            ->where('product_id', $productId)
            ->first();

        return $row ? (array) $row : null;
    }

    /**
     * Get all WHMCS products joined with their hourly rate config.
     */
    public static function getProductsWithRates()
    {
        $products = Capsule::table('tblproducts')
            ->leftJoin(
                self::TABLE_RATES,
                'tblproducts.id',
                '=',
                self::TABLE_RATES . '.product_id'
            )
            ->select(
                'tblproducts.id',
                'tblproducts.name',
                Capsule::raw('COALESCE(' . self::TABLE_RATES . '.hourly_rate, 0) as hourly_rate'),
                Capsule::raw('COALESCE(' . self::TABLE_RATES . '.enabled, 0) as enabled')
            )
            ->orderBy('tblproducts.name')
            ->get();

        return array_map(function ($p) {
            return (array) $p;
        }, $products->toArray());
    }

    /**
     * Get list of product IDs that are enabled for hourly billing.
     */
    public static function getEnabledProductIds()
    {
        return Capsule::table(self::TABLE_RATES)
            ->where('enabled', 1)
            ->where('hourly_rate', '>', 0)
            ->pluck('product_id')
            ->toArray();
    }

    /* ------------------------------------------------------------------ */
    /* Service state tracking                                             */
    /* ------------------------------------------------------------------ */

    /**
     * Register a service as an hourly server (called on create).
     */
    public static function registerService($serviceId, $clientId, $productId, $rate)
    {
        Capsule::table(self::TABLE_SERVICES)->updateOrInsert(
            ['service_id' => $serviceId],
            [
                'client_id'       => $clientId,
                'product_id'      => $productId,
                'hourly_rate'     => $rate,
                'last_charged_at' => date('Y-m-d H:i:s'),
                'suspended_at'    => null,
                'updated_at'      => date('Y-m-d H:i:s'),
                'created_at'      => date('Y-m-d H:i:s'),
            ]
        );
    }

    /**
     * Get tracking record for a service.
     */
    public static function getService($serviceId)
    {
        $row = Capsule::table(self::TABLE_SERVICES)
            ->where('service_id', $serviceId)
            ->first();

        return $row ? (array) $row : null;
    }

    /**
     * Remove tracking record (on termination/deletion).
     */
    public static function removeService($serviceId)
    {
        Capsule::table(self::TABLE_SERVICES)
            ->where('service_id', $serviceId)
            ->delete();
    }

    /**
     * Mark a service as suspended (records timestamp).
     */
    public static function markSuspended($serviceId)
    {
        Capsule::table(self::TABLE_SERVICES)
            ->where('service_id', $serviceId)
            ->update([
                'suspended_at' => date('Y-m-d H:i:s'),
                'updated_at'   => date('Y-m-d H:i:s'),
            ]);
    }

    /**
     * Clear suspension state (when re-activated after top-up).
     */
    public static function clearSuspended($serviceId)
    {
        Capsule::table(self::TABLE_SERVICES)
            ->where('service_id', $serviceId)
            ->update([
                'suspended_at'       => null,
                'low_balance_warned' => 0,
                'updated_at'         => date('Y-m-d H:i:s'),
            ]);
    }

    /**
     * Record a successful charge.
     */
    public static function recordCharge($serviceId, $amount)
    {
        Capsule::table(self::TABLE_SERVICES)
            ->where('service_id', $serviceId)
            ->update([
                'last_charged_at' => date('Y-m-d H:i:s'),
                'updated_at'      => date('Y-m-d H:i:s'),
            ]);

        Capsule::table(self::TABLE_SERVICES)
            ->where('service_id', $serviceId)
            ->increment('total_charged', $amount);
    }

    /**
     * Mark that a low balance warning has been sent.
     */
    public static function markLowBalanceWarned($serviceId)
    {
        Capsule::table(self::TABLE_SERVICES)
            ->where('service_id', $serviceId)
            ->update(['low_balance_warned' => 1]);
    }

    /**
     * Fetch all active (non-terminated) hourly services that need processing.
     * Joins with hosting + client tables.
     */
    public static function getServicesForBilling()
    {
        return Capsule::table(self::TABLE_SERVICES . ' as hs')
            ->join('tblhosting as h', 'hs.service_id', '=', 'h.id')
            ->whereIn('h.domainstatus', ['Active', 'Suspended'])
            ->select(
                'hs.service_id',
                'hs.client_id',
                'hs.product_id',
                'hs.hourly_rate',
                'hs.suspended_at',
                'hs.low_balance_warned',
                'h.domainstatus'
            )
            ->get();
    }

    /* ------------------------------------------------------------------ */
    /* Dashboard / reporting                                              */
    /* ------------------------------------------------------------------ */

    public static function getActiveHourlyServers()
    {
        $rows = Capsule::table(self::TABLE_SERVICES . ' as hs')
            ->join('tblhosting as h', 'hs.service_id', '=', 'h.id')
            ->join('tblclients as c', 'hs.client_id', '=', 'c.id')
            ->join('tblproducts as p', 'hs.product_id', '=', 'p.id')
            ->select(
                'hs.service_id',
                'hs.hourly_rate',
                'hs.suspended_at',
                'h.domainstatus',
                'p.name as product_name',
                'c.credit',
                Capsule::raw("CONCAT(c.firstname,' ',c.lastname) as client_name")
            )
            ->orderBy('hs.service_id', 'desc')
            ->get();

        return array_map(function ($r) {
            return (array) $r;
        }, $rows->toArray());
    }

    public static function getDashboardStats()
    {
        $active = Capsule::table(self::TABLE_SERVICES . ' as hs')
            ->join('tblhosting as h', 'hs.service_id', '=', 'h.id')
            ->where('h.domainstatus', 'Active')
            ->count();

        $suspended = Capsule::table(self::TABLE_SERVICES . ' as hs')
            ->join('tblhosting as h', 'hs.service_id', '=', 'h.id')
            ->where('h.domainstatus', 'Suspended')
            ->count();

        $charged24h = Capsule::table(self::TABLE_LOGS)
            ->where('action', 'charge')
            ->where('created_at', '>=', date('Y-m-d H:i:s', strtotime('-24 hours')))
            ->sum('amount');

        $chargedTotal = Capsule::table(self::TABLE_SERVICES)->sum('total_charged');

        return [
            'active_servers'    => $active,
            'suspended_servers' => $suspended,
            'charged_24h'       => $charged24h ?: 0,
            'charged_total'     => $chargedTotal ?: 0,
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Logging & meta                                                     */
    /* ------------------------------------------------------------------ */

    public static function log($serviceId, $action, $amount = null, $details = '')
    {
        Capsule::table(self::TABLE_LOGS)->insert([
            'service_id' => $serviceId,
            'action'     => $action,
            'amount'     => $amount,
            'details'    => $details,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public static function getLogs($limit = 100)
    {
        $rows = Capsule::table(self::TABLE_LOGS)
            ->orderBy('id', 'desc')
            ->limit($limit)
            ->get();

        return array_map(function ($r) {
            return (array) $r;
        }, $rows->toArray());
    }

    public static function setMeta($key, $value)
    {
        Capsule::table(self::TABLE_META)->updateOrInsert(
            ['meta_key' => $key],
            ['meta_value' => $value]
        );
    }

    public static function getMeta($key, $default = null)
    {
        $row = Capsule::table(self::TABLE_META)
            ->where('meta_key', $key)
            ->first();

        return $row ? $row->meta_value : $default;
    }

    public static function getLastCronRun()
    {
        return self::getMeta('last_cron_run', 'Never executed yet');
    }
}
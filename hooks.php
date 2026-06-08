<?php
/**
 * Hooks for the Hourly Billing module.
 *
 * @package HourlyBilling
 */

if (!defined("WHMCS")) {
    die("This file cannot be accessed directly");
}

use WHMCS\Database\Capsule;

require_once __DIR__ . '/lib/Database.php';
require_once __DIR__ . '/lib/Helper.php';
require_once __DIR__ . '/lib/BillingEngine.php';
require_once __DIR__ . '/lib/ServerManager.php';

/**
 * Load addon settings as an associative array.
 */
function hourly_billing_getSettings()
{
    $rows = Capsule::table('tbladdonmodules')
        ->where('module', 'hourly_billing')
        ->pluck('value', 'setting')
        ->toArray();

    return array_merge([
        'minimum_hours_required'    => 24,
        'terminate_grace_hours'     => 2,
        'low_balance_warning_hours' => 6,
        'enable_logging'            => 'on',
    ], $rows);
}

/* ====================================================================== */
/* 1. AUTO-REGISTER UNTRACKED SERVERS (runs BEFORE billing)               */
/* ====================================================================== */
add_hook('AfterCronJob', 1, function ($vars) {
    $enabledIds = HourlyBilling\Database::getEnabledProductIds();
    if (empty($enabledIds)) {
        return;
    }

    $untracked = Capsule::table('tblhosting')
        ->whereIn('packageid', $enabledIds)
        ->whereIn('domainstatus', ['Active', 'Suspended'])
        ->whereNotIn('id', function ($q) {
            $q->select('service_id')->from('mod_hourly_billing_services');
        })
        ->pluck('id');

    foreach ($untracked as $sid) {
        hourly_billing_registerServiceById($sid);
    }
});

/* ====================================================================== */
/* 2. HOURLY BILLING CRON (runs AFTER auto-register)                      */
/* ====================================================================== */
add_hook('AfterCronJob', 5, function ($vars) {
    hourly_billing_maybeRunBilling();
});

function hourly_billing_maybeRunBilling($force = false)
{
    $lastRunKey = 'last_billing_execution';
    $lastRun    = HourlyBilling\Database::getMeta($lastRunKey, 0);
    $now        = time();

    if (!$force && $lastRun && ($now - (int) $lastRun) < 3600) {
        return;
    }

    HourlyBilling\Database::setMeta($lastRunKey, $now);

    $settings = hourly_billing_getSettings();
    $engine   = new HourlyBilling\BillingEngine($settings);
    $engine->run();
}

/* ====================================================================== */
/* 3. ORDER VALIDATION - minimum hours credit requirement                 */
/* ====================================================================== */
add_hook('ShoppingCartValidateCheckout', 1, function ($vars) {
    $settings   = hourly_billing_getSettings();
    $minHours   = (int) $settings['minimum_hours_required'];
    $enabledIds = HourlyBilling\Database::getEnabledProductIds();

    if (empty($enabledIds)) {
        return;
    }

    $cart = isset($_SESSION['cart']['products']) ? $_SESSION['cart']['products'] : [];
    if (empty($cart)) {
        return;
    }

    $requiredCredit   = 0.0;
    $hasHourlyProduct = false;

    foreach ($cart as $item) {
        $pid = (int) $item['pid'];
        if (in_array($pid, $enabledIds)) {
            $rate = HourlyBilling\Database::getProductRate($pid);
            if ($rate && $rate['hourly_rate'] > 0) {
                $requiredCredit += ($rate['hourly_rate'] * $minHours);
                $hasHourlyProduct = true;
            }
        }
    }

    if (!$hasHourlyProduct) {
        return;
    }

    $clientId = 0;
    if (isset($_SESSION['cart']['user']['id'])) {
        $clientId = (int) $_SESSION['cart']['user']['id'];
    } elseif (isset($_SESSION['uid'])) {
        $clientId = (int) $_SESSION['uid'];
    }

    $credit = 0.0;
    if ($clientId) {
        $credit = (float) Capsule::table('tblclients')
            ->where('id', $clientId)
            ->value('credit');
    }

    if ($credit < $requiredCredit) {
        $needed = HourlyBilling\Helper::formatMoney($requiredCredit);
        $have   = HourlyBilling\Helper::formatMoney($credit);

        return "You must have at least {$needed} credit to order this hourly server "
             . "({$minHours} hours minimum). Your current credit balance is {$have}. "
             . "Please add funds to your account before placing this order.";
    }
});

/* ====================================================================== */
/* 4. REGISTER SERVER AS HOURLY                                           */
/* ====================================================================== */

/**
 * Shared registration logic. Safe to call multiple times (idempotent).
 */
function hourly_billing_registerServiceById($serviceId)
{
    $serviceId = (int) $serviceId;
    if ($serviceId <= 0) {
        return;
    }

    if (HourlyBilling\Database::getService($serviceId)) {
        return;
    }

    $hosting = Capsule::table('tblhosting')->where('id', $serviceId)->first();
    if (!$hosting) {
        return;
    }

    if (!in_array($hosting->domainstatus, ['Active', 'Suspended'])) {
        return;
    }

    $productId = (int) $hosting->packageid;
    $clientId  = (int) $hosting->userid;

    $rate = HourlyBilling\Database::getProductRate($productId);
    if (!$rate || !$rate['enabled'] || $rate['hourly_rate'] <= 0) {
        return;
    }

    $hourlyRate = (float) $rate['hourly_rate'];

    HourlyBilling\Database::registerService($serviceId, $clientId, $productId, $hourlyRate);

    // Charge the very first hour immediately.
    Capsule::table('tblclients')->where('id', $clientId)->decrement('credit', $hourlyRate);
    Capsule::table('tblcredit')->insert([
        'clientid'    => $clientId,
        'date'        => date('Y-m-d'),
        'description' => 'Hourly billing - initial hour - Service #' . $serviceId,
        'amount'      => -1 * $hourlyRate,
    ]);
    HourlyBilling\Database::recordCharge($serviceId, $hourlyRate);
    HourlyBilling\Database::log($serviceId, 'create', $hourlyRate, 'Hourly server registered. First hour charged.');
}

add_hook('AfterModuleCreate', 1, function ($vars) {
    if (isset($vars['params']['serviceid'])) {
        hourly_billing_registerServiceById($vars['params']['serviceid']);
    }
});

add_hook('AcceptOrder', 1, function ($vars) {
    $orderId = (int) $vars['orderid'];
    $serviceIds = Capsule::table('tblhosting')
        ->where('orderid', $orderId)
        ->pluck('id');
    foreach ($serviceIds as $sid) {
        hourly_billing_registerServiceById($sid);
    }
});

add_hook('AfterModuleUnsuspend', 1, function ($vars) {
    if (isset($vars['params']['serviceid'])) {
        hourly_billing_registerServiceById($vars['params']['serviceid']);
    }
});

/* ====================================================================== */
/* 5. STOP TRACKING ON TERMINATION                                        */
/* ====================================================================== */
add_hook('PreModuleTerminate', 1, function ($vars) {
    $serviceId = (int) $vars['params']['serviceid'];

    $service = HourlyBilling\Database::getService($serviceId);
    if ($service) {
        HourlyBilling\Database::log($serviceId, 'terminate_external', null, 'Service terminated externally; tracking removed.');
        HourlyBilling\Database::removeService($serviceId);
    }
});

/* ====================================================================== */
/* 6. IMMEDIATE TERMINATION ON CLIENT CANCELLATION                        */
/* ====================================================================== */
add_hook('CancellationRequest', 1, function ($vars) {
    $serviceId = (int) $vars['relid'];

    $service = HourlyBilling\Database::getService($serviceId);
    if (!$service) {
        return;
    }

    $settings = hourly_billing_getSettings();
    $manager  = new HourlyBilling\ServerManager($settings);
    $manager->terminateByClient($serviceId);
});

/* ====================================================================== */
/* 7. HOURLY NOTICE ON CART PAGE                                          */
/* ====================================================================== */
add_hook('ClientAreaPageCart', 1, function ($vars) {
    $settings = hourly_billing_getSettings();
    return [
        'hourlyBillingNotice' => sprintf(
            'Hourly servers require a minimum credit of %d hours. '
            . 'If your credit runs out, the server will be suspended and '
            . 'permanently deleted %d hour(s) later.',
            (int) $settings['minimum_hours_required'],
            (int) $settings['terminate_grace_hours']
        ),
    ];
});

/* ====================================================================== */
/* 8. CLIENT AREA SIDEBAR LINK (uses session uid for compatibility)       */
/* ====================================================================== */
add_hook('ClientAreaSecondaryNavbar', 1, function ($secondaryNavbar) {
    $clientId = isset($_SESSION['uid']) ? (int) $_SESSION['uid'] : 0;
    if ($clientId <= 0) {
        return;
    }

    $hasServices = Capsule::table('mod_hourly_billing_services')
        ->where('client_id', $clientId)
        ->exists();

    if (!$hasServices) {
        return;
    }

    if (!is_null($secondaryNavbar) && is_null($secondaryNavbar->getChild('Hourly Servers'))) {
        $secondaryNavbar->addChild('Hourly Servers', [
            'uri'   => 'index.php?m=hourly_billing',
            'order' => 100,
            'icon'  => 'fas fa-clock',
        ]);
    }
});
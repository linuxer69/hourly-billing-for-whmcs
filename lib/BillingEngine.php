<?php
/**
 * Core hourly billing engine.
 *
 * @package HourlyBilling
 */

namespace HourlyBilling;

use WHMCS\Database\Capsule;

if (!defined("WHMCS")) {
    die("This file cannot be accessed directly");
}

class BillingEngine
{
    /** @var array Module settings (from addon config). */
    protected $settings;

    /** @var ServerManager */
    protected $serverManager;

    public function __construct(array $settings)
    {
        $this->settings = $settings;
        $this->serverManager = new ServerManager($settings);
    }

    /**
     * Main entry point. Called by the hourly cron hook.
     */
    public function run()
    {
        $services = Database::getServicesForBilling();

        foreach ($services as $service) {
            try {
                $this->processService((array) $service);
            } catch (\Throwable $e) {
                Database::log(
                    $service->service_id,
                    'error',
                    null,
                    'Processing failed: ' . $e->getMessage()
                );
                logActivity('HourlyBilling error on service ' . $service->service_id . ': ' . $e->getMessage());
            }
        }

        Database::setMeta('last_cron_run', date('Y-m-d H:i:s') . ' (' . count($services) . ' services processed)');
    }

    /**
     * Process a single service depending on its current status.
     */
    protected function processService(array $service)
    {
        $status = $service['domainstatus'];

        if ($status === 'Active') {
            $this->handleActiveService($service);
        } elseif ($status === 'Suspended') {
            $this->handleSuspendedService($service);
        }
    }

    /**
     * Active server: charge one hour, suspend if insufficient credit.
     * Guards against double-charging within the same hour.
     */
    protected function handleActiveService(array $service)
    {
        $serviceId = $service['service_id'];
        $clientId  = $service['client_id'];
        $rate      = (float) $service['hourly_rate'];

        // --- Prevent double-charging: ensure ~1 hour has passed since last charge ---
        $tracking = Database::getService($serviceId);
        if ($tracking && !empty($tracking['last_charged_at'])) {
            $secsSince = time() - strtotime($tracking['last_charged_at']);
            if ($secsSince < 3540) { // 59 minutes tolerance
                return; // Not yet an hour, skip.
            }
        }

        $credit = $this->getClientCredit($clientId);

        // Not enough to pay for this hour -> suspend now.
        if ($credit < $rate) {
            $this->suspendService($serviceId, $clientId, 'Insufficient credit for next hour.');
            return;
        }

        // Deduct one hour from credit balance.
        $this->deductCredit($clientId, $rate, $serviceId);
        Database::recordCharge($serviceId, $rate);
        Database::log($serviceId, 'charge', $rate, 'Hourly charge applied. Credit before: ' . $credit);

        // Low balance warning check.
        $this->maybeSendLowBalanceWarning($service, $credit - $rate);
    }

    /**
     * Suspended server: top-up reactivation OR terminate after grace period.
     */
    protected function handleSuspendedService(array $service)
    {
        $serviceId = $service['service_id'];
        $clientId  = $service['client_id'];
        $rate      = (float) $service['hourly_rate'];

        $credit = $this->getClientCredit($clientId);

        // Client topped up enough -> reactivate and charge the new hour.
        if ($credit >= $rate) {
            $this->reactivateService($serviceId, $clientId, $rate, $credit);
            return;
        }

        // Still no credit: check grace period for termination.
        $graceHours  = (int) $this->settings['terminate_grace_hours'];
        $suspendedAt = $service['suspended_at'];

        if ($suspendedAt) {
            $hoursSinceSuspend = (time() - strtotime($suspendedAt)) / 3600;
            if ($hoursSinceSuspend >= $graceHours) {
                $this->terminateService($serviceId, $clientId, 'Grace period expired without top-up.');
            }
        }
    }

    /**
     * Reactivate a suspended server after a top-up.
     */
    protected function reactivateService($serviceId, $clientId, $rate, $credit)
    {
        $result = $this->serverManager->unsuspend($serviceId);

        if ($result['success']) {
            Database::clearSuspended($serviceId);

            $this->deductCredit($clientId, $rate, $serviceId);
            Database::recordCharge($serviceId, $rate);

            Database::log($serviceId, 'reactivate', $rate, 'Server reactivated after top-up. Credit: ' . $credit);
            $this->sendEmail($clientId, $serviceId, 'reactivated');
        } else {
            Database::log($serviceId, 'error', null, 'Reactivation failed: ' . $result['message']);
        }
    }

    /**
     * Suspend a server (zero/insufficient credit).
     */
    protected function suspendService($serviceId, $clientId, $reason)
    {
        $result = $this->serverManager->suspend($serviceId, $reason);

        if ($result['success']) {
            Database::markSuspended($serviceId);
            Database::log($serviceId, 'suspend', null, $reason);
            $this->sendEmail($clientId, $serviceId, 'suspended');
        } else {
            Database::log($serviceId, 'error', null, 'Suspend failed: ' . $result['message']);
        }
    }

    /**
     * Terminate a server completely.
     */
    protected function terminateService($serviceId, $clientId, $reason)
    {
        $result = $this->serverManager->terminate($serviceId);

        if ($result['success']) {
            Database::log($serviceId, 'terminate', null, $reason);
            Database::removeService($serviceId);
            $this->sendEmail($clientId, $serviceId, 'terminated');
        } else {
            Database::log($serviceId, 'error', null, 'Terminate failed: ' . $result['message']);
        }
    }

    /* ------------------------------------------------------------------ */
    /* Credit balance helpers (use WHMCS native credit)                   */
    /* ------------------------------------------------------------------ */

    protected function getClientCredit($clientId)
    {
        return (float) Capsule::table('tblclients')
            ->where('id', $clientId)
            ->value('credit');
    }

    protected function deductCredit($clientId, $amount, $serviceId)
    {
        Capsule::table('tblclients')
            ->where('id', $clientId)
            ->decrement('credit', $amount);

        Capsule::table('tblcredit')->insert([
            'clientid'    => $clientId,
            'date'        => date('Y-m-d'),
            'description' => 'Hourly billing charge - Service #' . $serviceId,
            'amount'      => -1 * $amount,
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* Notifications                                                      */
    /* ------------------------------------------------------------------ */

    protected function maybeSendLowBalanceWarning(array $service, $remainingCredit)
    {
        if (!empty($service['low_balance_warned'])) {
            return;
        }

        $rate = (float) $service['hourly_rate'];
        if ($rate <= 0) {
            return;
        }

        $warningHours = (int) $this->settings['low_balance_warning_hours'];
        $hoursLeft = $remainingCredit / $rate;

        if ($hoursLeft <= $warningHours) {
            $this->sendEmail($service['client_id'], $service['service_id'], 'low_balance', [
                'hours_left' => round($hoursLeft, 1),
            ]);
            Database::markLowBalanceWarned($service['service_id']);
            Database::log($service['service_id'], 'warning', null, 'Low balance warning sent. Hours left: ' . round($hoursLeft, 1));
        }
    }

    protected function sendEmail($clientId, $serviceId, $type, array $extra = [])
    {
        $templates = [
            'low_balance' => 'Hourly Server Low Balance Warning',
            'suspended'   => 'Hourly Server Suspended',
            'reactivated' => 'Hourly Server Reactivated',
            'terminated'  => 'Hourly Server Terminated',
        ];

        if (!isset($templates[$type])) {
            return;
        }

        try {
            localAPI('SendEmail', [
                'messagename'   => $templates[$type],
                'id'            => $serviceId,
                'customtype'    => 'product',
                'customsubject' => $templates[$type],
            ]);
        } catch (\Throwable $e) {
            Database::log($serviceId, 'error', null, 'Email send failed (' . $type . '): ' . $e->getMessage());
        }
    }
}
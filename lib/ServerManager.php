<?php
/**
 * Server operations wrapper.
 *
 * Performs Suspend / Unsuspend / Terminate on a hosting service by calling
 * the WHMCS Module* functions. WHMCS internally routes these to the
 * provisioning module assigned to the product (Virtualizor), so the actual
 * Virtualizor API calls (suspend VPS, delete VPS, etc.) are handled natively.
 *
 * @package HourlyBilling
 */

namespace HourlyBilling;

use WHMCS\Database\Capsule;

if (!defined("WHMCS")) {
    die("This file cannot be accessed directly");
}

class ServerManager
{
    /** @var array Module settings. */
    protected $settings;

    public function __construct(array $settings)
    {
        $this->settings = $settings;
    }

    /**
     * Suspend a service. WHMCS calls the Virtualizor module's _Suspend.
     */
    public function suspend($serviceId, $reason = 'Hourly billing - insufficient credit')
    {
        return $this->callModuleAction('ModuleSuspend', $serviceId, [
            'suspendreason' => $reason,
        ]);
    }

    /**
     * Unsuspend a service (after top-up).
     */
    public function unsuspend($serviceId)
    {
        return $this->callModuleAction('ModuleUnsuspend', $serviceId);
    }

    /**
     * Terminate a service. WHMCS calls the Virtualizor module's _Terminate,
     * which removes the VPS from Virtualizor, then we mark the hosting as
     * Terminated.
     */
    public function terminate($serviceId)
    {
        $result = $this->callModuleAction('ModuleTerminate', $serviceId);

        if ($result['success']) {
            // Mark the hosting record as terminated.
            Capsule::table('tblhosting')
                ->where('id', $serviceId)
                ->update([
                    'domainstatus'  => 'Terminated',
                    'termination_date' => date('Y-m-d'),
                ]);
        }

        return $result;
    }

    /**
     * Generic dispatcher to a WHMCS Module action via localAPI.
     *
     * @param string $action    ModuleSuspend|ModuleUnsuspend|ModuleTerminate
     * @param int    $serviceId Hosting service ID
     * @param array  $extra     Extra parameters
     * @return array            ['success' => bool, 'message' => string]
     */
    protected function callModuleAction($action, $serviceId, array $extra = [])
    {
        $postData = array_merge([
            'serviceid' => $serviceId,
        ], $extra);

        try {
            $response = localAPI($action, $postData);

            if (isset($response['result']) && $response['result'] === 'success') {
                return [
                    'success' => true,
                    'message' => 'OK',
                ];
            }

            return [
                'success' => false,
                'message' => isset($response['message'])
                    ? $response['message']
                    : 'Unknown error from ' . $action,
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Immediate termination requested by the client (cancel button).
     * Used by the hook. Terminates instantly and stops billing.
     */
    public function terminateByClient($serviceId)
    {
        $result = $this->terminate($serviceId);

        if ($result['success']) {
            Database::log($serviceId, 'client_terminate', null, 'Server deleted on client request. No further charges.');
            Database::removeService($serviceId);
        } else {
            Database::log($serviceId, 'error', null, 'Client termination failed: ' . $result['message']);
        }

        return $result;
    }
}
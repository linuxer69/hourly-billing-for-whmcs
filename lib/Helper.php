<?php
/**
 * Helper utilities for the Hourly Billing module.
 *
 * @package HourlyBilling
 */

namespace HourlyBilling;

use WHMCS\Database\Capsule;

if (!defined("WHMCS")) {
    die("This file cannot be accessed directly");
}

class Helper
{
    /**
     * Format an amount using the WHMCS default currency.
     */
    public static function formatMoney($amount)
    {
        static $currency = null;

        if ($currency === null) {
            $row = Capsule::table('tblcurrencies')
                ->where('default', 1)
                ->first();
            $currency = $row ?: (object) ['prefix' => '', 'suffix' => '', 'code' => ''];
        }

        return $currency->prefix . number_format((float) $amount, 2) . $currency->suffix;
    }

    /**
     * Render the admin navigation tabs.
     */
    public static function renderTabs($modulelink, $active)
    {
        $tabs = [
            'dashboard' => 'Dashboard',
            'products'  => 'Product Rates',
            'servers'   => 'Active Servers',
            'logs'      => 'Logs',
        ];

        $safeLink = htmlspecialchars($modulelink, ENT_QUOTES);

        $html = '<ul class="nav nav-tabs" style="margin-bottom:20px;">';
        foreach ($tabs as $key => $label) {
            $cls = ($active === $key) ? ' class="active"' : '';
            $html .= '<li' . $cls . '><a href="' . $safeLink . '&action=' . $key . '">' . $label . '</a></li>';
        }
        $html .= '</ul>';

        return $html;
    }

    /**
     * Return a coloured status badge for a hosting status.
     */
    public static function statusBadge($status)
    {
        $map = [
            'Active'     => 'success',
            'Suspended'  => 'warning',
            'Terminated' => 'danger',
            'Pending'    => 'info',
        ];
        $color = isset($map[$status]) ? $map[$status] : 'default';

        return '<span class="label label-' . $color . '">' . htmlspecialchars($status) . '</span>';
    }

    /**
     * Compute how many hours of runtime a credit balance covers.
     */
    public static function hoursRemaining($credit, $hourlyRate)
    {
        if ($hourlyRate <= 0) {
            return 0;
        }
        return floor($credit / $hourlyRate);
    }

    /**
     * Generate/retrieve a CSRF token stored in the session.
     */
    public static function csrfToken()
    {
        if (empty($_SESSION['hourlybilling_csrf'])) {
            $_SESSION['hourlybilling_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['hourlybilling_csrf'];
    }

    /**
     * Output a hidden CSRF input field for forms.
     */
    public static function csrfField()
    {
        return '<input type="hidden" name="csrf_token" value="'
            . htmlspecialchars(self::csrfToken(), ENT_QUOTES) . '">';
    }

    /**
     * Validate submitted CSRF token. Returns true/false.
     */
    public static function verifyCsrf()
    {
        $sent   = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : '';
        $stored = isset($_SESSION['hourlybilling_csrf']) ? (string) $_SESSION['hourlybilling_csrf'] : '';

        return !empty($sent) && !empty($stored) && hash_equals($stored, $sent);
    }
}
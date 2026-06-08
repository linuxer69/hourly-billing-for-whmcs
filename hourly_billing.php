<?php
/**
 * WHMCS Hourly Billing Addon Module
 *
 * Provides hourly billing for any WHMCS product using Credit Balance.
 * Charges client credit every hour, suspends on zero balance,
 * and terminates after a configurable grace period.
 *
 * @package    HourlyBilling
 * @author     TLFHost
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
 * Module configuration & admin-area settings.
 */
function hourly_billing_config()
{
    return [
        'name'        => 'Hourly Billing',
        'description' => 'Hourly billing system for any WHMCS product using credit balance.',
        'author'      => 'TLFHost',
        'language'    => 'english',
        'version'     => '1.0.0',
        'fields'      => [
            'minimum_hours_required' => [
                'FriendlyName' => 'Minimum Hours Required',
                'Type'         => 'text',
                'Size'         => '5',
                'Default'      => '24',
                'Description'  => 'Minimum hours of credit a client must have to order an hourly product.',
            ],
            'terminate_grace_hours' => [
                'FriendlyName' => 'Termination Grace Hours',
                'Type'         => 'text',
                'Size'         => '5',
                'Default'      => '2',
                'Description'  => 'Hours after suspension (zero balance) before the server is terminated.',
            ],
            'low_balance_warning_hours' => [
                'FriendlyName' => 'Low Balance Warning Hours',
                'Type'         => 'text',
                'Size'         => '5',
                'Default'      => '6',
                'Description'  => 'Send an email warning when remaining credit covers fewer than this many hours.',
            ],
            'enable_logging' => [
                'FriendlyName' => 'Enable Logging',
                'Type'         => 'yesno',
                'Default'      => 'yes',
                'Description'  => 'Log all billing actions for debugging.',
            ],
        ],
    ];
}

/**
 * Activation: create required database tables + email templates.
 */
function hourly_billing_activate()
{
    try {
        HourlyBilling\Database::install();
        hourly_billing_createEmailTemplates();

        return [
            'status'      => 'success',
            'description' => 'Hourly Billing module activated. Tables and email templates created successfully.',
        ];
    } catch (\Throwable $e) {
        return [
            'status'      => 'error',
            'description' => 'Activation failed: ' . $e->getMessage(),
        ];
    }
}

/**
 * Deactivation: keep tables (safe). Drop only on explicit uninstall.
 */
function hourly_billing_deactivate()
{
    return [
        'status'      => 'success',
        'description' => 'Hourly Billing module deactivated. Data tables were preserved.',
    ];
}

/**
 * Create the email templates the module relies on (idempotent).
 */
function hourly_billing_createEmailTemplates()
{
    $templates = [
        'Hourly Server Low Balance Warning' => [
            'subject' => 'Low Credit Balance Warning - Your Hourly Server',
            'message' => '<p>Hi {$client_name},</p>'
                . '<p>Your credit balance is running low. Your hourly server '
                . '<strong>#{$service_id}</strong> may be suspended soon if you do not add funds.</p>'
                . '<p>Please top up your account to keep your server running without interruption.</p>'
                . '<p>{$signature}</p>',
        ],
        'Hourly Server Suspended' => [
            'subject' => 'Your Hourly Server Has Been Suspended',
            'message' => '<p>Hi {$client_name},</p>'
                . '<p>Your hourly server <strong>#{$service_id}</strong> has been suspended '
                . 'because your credit balance was insufficient to cover the next hour.</p>'
                . '<p>Add funds now to reactivate it automatically. If left unpaid, the server '
                . 'will be permanently deleted after the grace period.</p>'
                . '<p>{$signature}</p>',
        ],
        'Hourly Server Reactivated' => [
            'subject' => 'Your Hourly Server Has Been Reactivated',
            'message' => '<p>Hi {$client_name},</p>'
                . '<p>Good news! Your hourly server <strong>#{$service_id}</strong> has been '
                . 'reactivated after your recent top-up. Hourly billing has resumed.</p>'
                . '<p>{$signature}</p>',
        ],
        'Hourly Server Terminated' => [
            'subject' => 'Your Hourly Server Has Been Terminated',
            'message' => '<p>Hi {$client_name},</p>'
                . '<p>Your hourly server <strong>#{$service_id}</strong> has been permanently '
                . 'terminated because the grace period expired without a credit top-up.</p>'
                . '<p>If this was a mistake, please contact our support team.</p>'
                . '<p>{$signature}</p>',
        ],
    ];

    foreach ($templates as $name => $tpl) {
        $exists = Capsule::table('tblemailtemplates')
            ->where('name', $name)
            ->exists();

        if (!$exists) {
            Capsule::table('tblemailtemplates')->insert([
                'type'     => 'product',
                'name'     => $name,
                'subject'  => $tpl['subject'],
                'message'  => $tpl['message'],
                'fromname' => '',
                'fromemail'=> '',
                'disabled' => 0,
                'custom'   => 1,
                'language' => '',
                'copyto'   => '',
                'plaintext'=> 0,
            ]);
        }
    }
}

/**
 * Admin area output.
 */
function hourly_billing_output($vars)
{
    $modulelink = $vars['modulelink'];
    $action     = isset($_REQUEST['action']) ? $_REQUEST['action'] : 'dashboard';

    // Handle product configuration save (POST only + CSRF protected)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['product_id'])) {

        if (!HourlyBilling\Helper::verifyCsrf()) {
            echo '<div class="errorbox">Invalid security token. Please refresh the page and try again.</div>';
            $action = 'products';
        } else {
            $productId = (int) $_POST['product_id'];
            $rate      = (float) ($_POST['hourly_rate'] ?? 0);
            $enabled   = isset($_POST['enabled']) ? 1 : 0;

            if ($productId > 0 && $rate >= 0) {
                HourlyBilling\Database::saveProductRate($productId, $rate, $enabled);
                echo '<div class="successbox">Product hourly rate saved successfully.</div>';
            } else {
                echo '<div class="errorbox">Invalid input. Please check the values.</div>';
            }
            $action = 'products';
        }
    }

    // Whitelist the action to prevent unexpected values.
    $allowed = ['dashboard', 'products', 'servers', 'logs'];
    if (!in_array($action, $allowed, true)) {
        $action = 'dashboard';
    }

    echo HourlyBilling\Helper::renderTabs($modulelink, $action);

    switch ($action) {
        case 'servers':
            hourly_billing_renderServers($modulelink);
            break;
        case 'products':
            hourly_billing_renderProducts($modulelink);
            break;
        case 'logs':
            hourly_billing_renderLogs($modulelink);
            break;
        case 'dashboard':
        default:
            hourly_billing_renderDashboard($modulelink, $vars);
            break;
    }
}

/**
 * Dashboard tab: statistics overview.
 */
function hourly_billing_renderDashboard($modulelink, $vars)
{
    $stats = HourlyBilling\Database::getDashboardStats();

    echo '<h3>Hourly Billing Dashboard</h3>';
    echo '<div class="row">';

    $cards = [
        ['Active Hourly Servers', $stats['active_servers'], 'fa-server', 'info'],
        ['Suspended (No Credit)', $stats['suspended_servers'], 'fa-pause-circle', 'warning'],
        ['Total Charged (24h)', HourlyBilling\Helper::formatMoney($stats['charged_24h']), 'fa-money', 'success'],
        ['Total Charged (All)', HourlyBilling\Helper::formatMoney($stats['charged_total']), 'fa-chart-bar', 'primary'],
    ];

    foreach ($cards as $card) {
        echo '<div class="col-md-3">';
        echo '<div class="panel panel-' . $card[3] . '">';
        echo '<div class="panel-body" style="text-align:center;">';
        echo '<i class="fa ' . $card[2] . ' fa-2x"></i>';
        echo '<h4>' . htmlspecialchars((string) $card[1]) . '</h4>';
        echo '<p>' . htmlspecialchars($card[0]) . '</p>';
        echo '</div></div></div>';
    }
    echo '</div>';

    echo '<div class="panel panel-default">';
    echo '<div class="panel-heading"><strong>Active Configuration</strong></div>';
    echo '<div class="panel-body">';
    echo '<ul>';
    echo '<li><strong>Minimum Hours Required:</strong> ' . (int) $vars['minimum_hours_required'] . ' hours</li>';
    echo '<li><strong>Termination Grace:</strong> ' . (int) $vars['terminate_grace_hours'] . ' hours after suspension</li>';
    echo '<li><strong>Low Balance Warning:</strong> ' . (int) $vars['low_balance_warning_hours'] . ' hours remaining</li>';
    echo '</ul>';
    echo '</div></div>';

    echo '<div class="infobox"><strong>Cron Status:</strong> '
       . htmlspecialchars(HourlyBilling\Database::getLastCronRun()) . '</div>';
}

/**
 * Products tab: assign hourly rates to WHMCS products.
 */
function hourly_billing_renderProducts($modulelink)
{
    $products = HourlyBilling\Database::getProductsWithRates();
    $safeLink = htmlspecialchars($modulelink, ENT_QUOTES);

    echo '<h3>Product Hourly Rates</h3>';
    echo '<p>Enable hourly billing per product and set the hourly rate. '
       . 'Only enabled products will be billed hourly. Works with any product type '
       . '(VPS, dedicated, hosting, backup storage, etc.).</p>';

    echo '<table class="table table-striped">';
    echo '<thead><tr><th>Product</th><th>Hourly Rate</th><th>Enabled</th><th>Action</th></tr></thead>';
    echo '<tbody>';

    foreach ($products as $p) {
        $pid     = (int) $p['id'];
        $pname   = htmlspecialchars($p['name'], ENT_QUOTES);
        $rate    = htmlspecialchars((string) $p['hourly_rate'], ENT_QUOTES);
        $checked = !empty($p['enabled']) ? 'checked' : '';
        $formId  = 'hb-form-' . $pid;

        echo '<tr>';
        echo '<td>' . $pname . ' <small>(ID: ' . $pid . ')</small></td>';

        echo '<td><input type="number" step="any" min="0" name="hourly_rate" '
           . 'value="' . $rate . '" form="' . $formId . '" '
           . 'class="form-control" style="width:140px;"></td>';

        echo '<td><input type="checkbox" name="enabled" value="1" '
           . 'form="' . $formId . '" ' . $checked . '></td>';

        echo '<td>';
        echo '<form id="' . $formId . '" method="post" action="' . $safeLink . '">';
        echo HourlyBilling\Helper::csrfField();
        echo '<input type="hidden" name="product_id" value="' . $pid . '">';
        echo '<button type="submit" class="btn btn-sm btn-primary">Save</button>';
        echo '</form>';
        echo '</td>';

        echo '</tr>';
    }

    echo '</tbody></table>';
}

/**
 * Servers tab: list of active hourly servers.
 */
function hourly_billing_renderServers($modulelink)
{
    $servers = HourlyBilling\Database::getActiveHourlyServers();

    echo '<h3>Active Hourly Servers</h3>';
    echo '<table class="table table-striped">';
    echo '<thead><tr><th>Service ID</th><th>Client</th><th>Product</th><th>Rate/h</th>'
       . '<th>Client Credit</th><th>Status</th><th>Suspended At</th></tr></thead>';
    echo '<tbody>';

    foreach ($servers as $s) {
        $statusBadge = HourlyBilling\Helper::statusBadge($s['domainstatus']);
        echo '<tr>';
        echo '<td>' . (int) $s['service_id'] . '</td>';
        echo '<td>' . htmlspecialchars($s['client_name']) . '</td>';
        echo '<td>' . htmlspecialchars($s['product_name']) . '</td>';
        echo '<td>' . HourlyBilling\Helper::formatMoney($s['hourly_rate']) . '</td>';
        echo '<td>' . HourlyBilling\Helper::formatMoney($s['credit']) . '</td>';
        echo '<td>' . $statusBadge . '</td>';
        echo '<td>' . htmlspecialchars($s['suspended_at'] ?: '-') . '</td>';
        echo '</tr>';
    }

    echo '</tbody></table>';
}

/**
 * Logs tab.
 */
function hourly_billing_renderLogs($modulelink)
{
    $logs = HourlyBilling\Database::getLogs(100);

    echo '<h3>Billing Logs (last 100)</h3>';
    echo '<table class="table table-condensed table-striped">';
    echo '<thead><tr><th>Time</th><th>Service</th><th>Action</th><th>Amount</th><th>Details</th></tr></thead>';
    echo '<tbody>';

    foreach ($logs as $log) {
        echo '<tr>';
        echo '<td>' . htmlspecialchars($log['created_at']) . '</td>';
        echo '<td>' . (int) $log['service_id'] . '</td>';
        echo '<td>' . htmlspecialchars($log['action']) . '</td>';
        echo '<td>' . ($log['amount'] !== null ? HourlyBilling\Helper::formatMoney($log['amount']) : '-') . '</td>';
        echo '<td>' . htmlspecialchars($log['details']) . '</td>';
        echo '</tr>';
    }

    echo '</tbody></table>';
}

/**
 * Client Area output for the Hourly Billing addon.
 * Accessible at: /index.php?m=hourly_billing
 */
function hourly_billing_clientarea($vars)
{
    $ca = new \WHMCS\ClientArea();
    $loggedInUserId = $ca->getUserID();

    if (!$loggedInUserId) {
        $loggedInUserId = $_SESSION['uid'] ?? 0;
    }

    if (!$loggedInUserId) {
        return [
            'pagetitle'    => 'Hourly Servers',
            'breadcrumb'   => ['index.php?m=hourly_billing' => 'Hourly Servers'],
            'templatefile' => 'clientarea',
            'requirelogin' => true,
            'vars'         => ['error' => 'You must be logged in to view this page.'],
        ];
    }

    $loggedInUserId = (int) $loggedInUserId;

    $credit = (float) Capsule::table('tblclients')
        ->where('id', $loggedInUserId)
        ->value('credit');

    // Use total_charged from the tracking table (fast, no per-service log counting).
    $services = Capsule::table('mod_hourly_billing_services as s')
        ->join('tblhosting as h', 's.service_id', '=', 'h.id')
        ->join('tblproducts as p', 's.product_id', '=', 'p.id')
        ->where('s.client_id', $loggedInUserId)
        ->select(
            's.service_id',
            's.hourly_rate',
            's.total_charged',
            's.created_at',
            's.suspended_at',
            'h.domain',
            'h.domainstatus',
            'p.name as product_name'
        )
        ->get();

    $rows = [];
    $totalHourlyRate = 0;

    foreach ($services as $svc) {
        $rate       = (float) $svc->hourly_rate;
        $totalSpent = (float) $svc->total_charged;
        $totalHours = $rate > 0 ? (int) round($totalSpent / $rate) : 0;

        if ($svc->domainstatus === 'Active') {
            $totalHourlyRate += $rate;
        }

        $rows[] = [
            'service_id'   => (int) $svc->service_id,
            'product_name' => $svc->product_name,
            'domain'       => $svc->domain ?: '-',
            'status'       => $svc->domainstatus,
            'hourly_rate'  => number_format($rate, 4),
            'hours_used'   => $totalHours,
            'total_spent'  => number_format($totalSpent, 2),
            'created_at'   => $svc->created_at,
            'suspended'    => !empty($svc->suspended_at),
        ];
    }

    $hoursRemaining = $totalHourlyRate > 0 ? floor($credit / $totalHourlyRate) : 0;
    $runsOutAt = $totalHourlyRate > 0
        ? date('Y-m-d H:i', time() + ($hoursRemaining * 3600))
        : 'N/A';

    $currencyRow = Capsule::table('tblcurrencies')
        ->where('default', 1)
        ->first();
    $curPrefix = $currencyRow ? $currencyRow->prefix : '';
    $curSuffix = $currencyRow ? $currencyRow->suffix : '';

    return [
        'pagetitle'    => 'My Hourly Servers',
        'breadcrumb'   => ['index.php?m=hourly_billing' => 'Hourly Servers'],
        'templatefile' => 'clientarea',
        'requirelogin' => true,
        'vars'         => [
            'credit'         => number_format($credit, 2),
            'creditRaw'      => $credit,
            'services'       => $rows,
            'hasServices'    => count($rows) > 0,
            'hourlyBurnRate' => number_format($totalHourlyRate, 4),
            'hoursRemaining' => $hoursRemaining,
            'runsOutAt'      => $runsOutAt,
            'lowBalance'     => ($totalHourlyRate > 0 && $hoursRemaining < 24),
            'curPrefix'      => $curPrefix,
            'curSuffix'      => $curSuffix,
        ],
    ];
}
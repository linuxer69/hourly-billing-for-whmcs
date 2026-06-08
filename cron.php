<?php
/**
 * Standalone hourly cron entry point.
 *
 * Add to your server crontab for precise hourly execution:
 *   0 * * * * php /path/to/whmcs/modules/addons/hourly_billing/cron.php
 *
 * @package HourlyBilling
 */

// Bootstrap WHMCS.
require __DIR__ . '/../../../init.php';

require_once __DIR__ . '/hooks.php';

// Force execution regardless of the 1-hour throttle.
hourly_billing_maybeRunBilling(true);

echo "Hourly billing cron executed at " . date('Y-m-d H:i:s') . PHP_EOL;
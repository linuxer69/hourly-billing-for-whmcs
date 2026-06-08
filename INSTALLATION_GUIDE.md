# Hourly Billing Module - Complete Installation & Usage Guide

Version: 1.0.0
Compatible with: WHMCS 8.x + Virtualizor provisioning module
Author: TLFHost

---

## TABLE OF CONTENTS

1. Prerequisites
2. File Upload
3. Module Activation
4. Module Configuration
5. Email Templates Setup (copy/paste ready)
6. Product Configuration (hourly rates)
7. Cron Job Setup (precise hourly execution)
8. Testing the Full Workflow
9. How Clients Use the System
10. Troubleshooting

---

## 1. PREREQUISITES

Before installing, make sure you have:

- [ ] WHMCS 8.0 or higher, fully installed and licensed
- [ ] Virtualizor provisioning module already installed and configured
- [ ] At least one WHMCS Product/Service linked to a Virtualizor server
- [ ] SSH or cPanel File Manager access to your hosting account
- [ ] Admin access to the WHMCS admin area
- [ ] The "Credit Balance" feature enabled in WHMCS (it is by default)

IMPORTANT: This module uses the native WHMCS Credit Balance system as the
client's wallet. Clients add funds to their credit, and the module deducts
hourly charges from it.

---

## 2. FILE UPLOAD

Upload the entire `hourly_billing` folder to your WHMCS installation:

    /path/to/whmcs/modules/addons/hourly_billing/

After upload, the structure must look exactly like this:

    modules/addons/hourly_billing/
    ├── hourly_billing.php
    ├── hooks.php
    ├── cron.php
    ├── INSTALLATION_GUIDE.md
    ├── lib/
    │   ├── Database.php
    │   ├── BillingEngine.php
    │   ├── ServerManager.php
    │   └── Helper.php
    ├── templates/
    │   (reserved for future use)
    └── lang/
        └── english.php

### Set correct file permissions (via SSH):

    cd /path/to/whmcs/modules/addons/hourly_billing/
    find . -type f -exec chmod 644 {} \;
    find . -type d -exec chmod 755 {} \;

---

## 3. MODULE ACTIVATION

1. Log in to WHMCS Admin Area.
2. Go to: System Settings (or Setup) > Addon Modules
3. Find "Hourly Billing" in the list.
4. Click "Activate".
5. On the access control screen, tick the admin roles allowed to use it
   (e.g. "Full Administrator"), then click "Save Changes".

When activated, the module automatically creates 4 database tables:
- mod_hourly_billing_rates
- mod_hourly_billing_services
- mod_hourly_billing_logs
- mod_hourly_billing_meta

If activation fails, see the Troubleshooting section.

---

## 4. MODULE CONFIGURATION

After activation, click "Configure" next to the module and set:

| Setting                     | Recommended | Meaning                                              |
|-----------------------------|-------------|------------------------------------------------------|
| Minimum Hours Required      | 24          | Credit (hours) a client must have to place an order  |
| Termination Grace Hours     | 2           | Hours after suspension before permanent deletion     |
| Low Balance Warning Hours   | 6           | Send warning email when this many hours of credit left|
| Enable Logging              | Yes         | Log all actions for debugging                        |

Click "Save Changes".

---

## 5. EMAIL TEMPLATES SETUP

The module sends 4 emails. You MUST create them in WHMCS or clients will
receive nothing on suspension/termination.

Go to: System Settings > Email Templates > Click "Create New Email Template"
For EACH template below:
- Type: "Product/Service"
- Unique Name: use the EXACT name shown (case-sensitive)
- Subject & Body: copy from below

------------------------------------------------------------------------
TEMPLATE 1
------------------------------------------------------------------------
Unique Name (EXACT): Hourly Server Low Balance Warning
Subject: Low Balance Warning - Your Hourly Server

Body:
Dear {$client_name},

This is a notice that your credit balance for the hourly server
"{$service_product_name}" is running low.

Your server will be suspended automatically once your credit is exhausted,
and permanently deleted shortly after.

Please add funds to your account to keep your server running:
{$whmcs_url}/clientarea.php?action=addfunds

Service: {$service_product_name}
Domain/Hostname: {$service_domain}

Thank you,
{$company_name}

------------------------------------------------------------------------
TEMPLATE 2
------------------------------------------------------------------------
Unique Name (EXACT): Hourly Server Suspended
Subject: Your Hourly Server Has Been Suspended

Body:
Dear {$client_name},

Your hourly server "{$service_product_name}" has been SUSPENDED because
your credit balance was insufficient to cover the next hour of usage.

To restore your server, please add funds immediately:
{$whmcs_url}/clientarea.php?action=addfunds

WARNING: If you do not add funds in time, your server will be PERMANENTLY
DELETED and all data will be lost.

Service: {$service_product_name}
Domain/Hostname: {$service_domain}

Thank you,
{$company_name}

------------------------------------------------------------------------
TEMPLATE 3
------------------------------------------------------------------------
Unique Name (EXACT): Hourly Server Reactivated

Subject: Your Hourly Server Has Been Reactivated

Body:
Dear {$client_name},

Good news! Your hourly server "{$service_product_name}" has been
REACTIVATED after your recent top-up. Hourly billing has resumed.

Service: {$service_product_name}
Domain/Hostname: {$service_domain}

Thank you,
{$company_name}

------------------------------------------------------------------------
TEMPLATE 4
------------------------------------------------------------------------
Unique Name (EXACT): Hourly Server Terminated

Subject: Your Hourly Server Has Been Permanently Deleted

Body:
Dear {$client_name},

Your hourly server "{$service_product_name}" has been PERMANENTLY DELETED
because the grace period after suspension expired without a top-up.

All data on this server has been removed and cannot be recovered.

If you wish to deploy a new server, please add funds and place a new order:
{$whmcs_url}/cart.php

Service: {$service_product_name}

Thank you,
{$company_name}

------------------------------------------------------------------------

After creating all 4 templates, double-check the Unique Names match
EXACTLY (including spaces and capitalization).

---

## 6. PRODUCT CONFIGURATION (Hourly Rates)

1. First make sure your VPS product exists and is linked to Virtualizor:
   - System Settings > Products/Services
   - Your product's "Module Settings" tab must use "Virtualizor"
   - Set the product's billing cycle to "Free" or "One Time" with price 0,
     because hourly billing is handled by THIS module, NOT by WHMCS cycles.

   IMPORTANT: Set the product recurring price to 0. The hourly charge is
   applied by this module from the client's credit. If you leave a normal
   recurring price, the client will be double-charged (WHMCS invoice + hourly).

2. Now assign the hourly rate:
   - Go to: Addons > Hourly Billing > "Product Rates" tab
   - Find your VPS product in the list
   - Enter the "Hourly Rate" (e.g. 0.50 means 0.50 currency units per hour)
   - Tick "Enabled"
   - Click "Save"

Example: If hourly rate = 0.50 and Minimum Hours = 24, a client needs at
least 12.00 credit (0.50 x 24) to place the order.

---

## 7. CRON JOB SETUP (Precise Hourly Execution)

This is the most important step. The module charges clients every hour
ONLY when its cron runs. Use a dedicated server crontab for accuracy.

### Step 7.1 - Find your PHP binary path

Via SSH, run:

    which php

Common results:
    /usr/bin/php
    /usr/local/bin/php
    /opt/cpanel/ea-php82/root/usr/bin/php   (cPanel with EA-PHP 8.2)

If you have multiple PHP versions, use the one matching your WHMCS
(PHP 8.1 or 8.2). On cPanel, prefer the ea-php82 path.

### Step 7.2 - Find your WHMCS path

Navigate to your WHMCS folder and run:

    pwd

Example result:
    /home/youruser/public_html

So the cron script full path becomes:
    /home/youruser/public_html/modules/addons/hourly_billing/cron.php

### Step 7.3 - Test the cron manually FIRST

Before scheduling, run it once by hand:

    /usr/bin/php -q /home/youruser/public_html/modules/addons/hourly_billing/cron.php

Expected output:
    Hourly billing cron executed at 2026-06-04 14:00:00

If you see an error, fix it before scheduling (see Troubleshooting).

### Step 7.4 - Add the crontab entry

Open the crontab editor:

    crontab -e

Add this single line at the bottom (adjust paths to YOUR server):

    0 * * * * /usr/bin/php -q /home/youruser/public_html/modules/addons/hourly_billing/cron.php >/dev/null 2>&1

Save and exit (in vi: press ESC, type :wq, press Enter).

Meaning of "0 * * * *":
    0  = at minute 0
    *  = every hour
    *  = every day of month
    *  = every month
    *  = every day of week
This runs EXACTLY at the top of every hour: 13:00, 14:00, 15:00, etc.

### Step 7.5 - Verify the crontab is saved

    crontab -l

You should see your line listed.

### Step 7.6 - Confirm in WHMCS

After the next full hour, go to:
    Addons > Hourly Billing > Dashboard
The "Cron Status" line should show the last execution time.

NOTE: This dedicated cron is INDEPENDENT of the main WHMCS System Cron.
Keep your normal WHMCS cron running as usual; this is an ADDITIONAL line
just for hourly billing.

### (Optional) cPanel users without SSH

If you use cPanel and have no SSH:
1. cPanel > Cron Jobs
2. Common Settings: choose "Once Per Hour (0 * * * *)"
3. Command:
       /usr/local/bin/php -q /home/youruser/public_html/modules/addons/hourly_billing/cron.php
4. Add New Cron Job.

---

## 8. TESTING THE FULL WORKFLOW

Perform this end-to-end test in a controlled way.

### Test 8.1 - Order validation (minimum credit)
1. Create a test client with 0 credit.
2. Try to order the hourly VPS product.
3. At checkout you should be BLOCKED with a message saying you need
   minimum credit (e.g. "You must have at least 12.00 credit...").
   => Validation works.

### Test 8.2 - Successful order + first charge
1. Add funds to the test client (e.g. 15.00 credit):
   Admin > client profile > Add Credit, OR client uses Add Funds.
2. Order the hourly VPS.
3. Approve/accept the order so Virtualizor provisions it.
4. Check: Addons > Hourly Billing > "Active Servers" - the server is listed.
5. Check the client's credit: it should be reduced by ONE hour immediately
   (the first hour is charged at creation).
6. Check Logs tab: a "create" entry with the charged amount.

### Test 8.3 - Hourly charging
1. Either wait for the next hour OR run the cron manually:
       /usr/bin/php cron.php
   (Note: manual runs respect the once-per-hour rule via cron.php force flag;
    cron.php always forces, so each manual run charges one hour.)
2. Verify the client's credit dropped by one more hour.
3. Logs tab shows a new "charge" entry.

### Test 8.4 - Low balance warning
1. Reduce the client's credit so only a few hours remain
   (e.g. below "Low Balance Warning Hours").
2. Run cron.php.
3. The client receives the "Low Balance Warning" email.
4. Logs tab shows a "warning" entry.

### Test 8.5 - Suspension on zero credit
1. Reduce credit below one hourly rate.
2. Run cron.php.
3. The server is SUSPENDED in Virtualizor and WHMCS.
4. The client receives the "Suspended" email.
5. Logs tab shows a "suspend" entry; "Suspended At" timestamp appears.

### Test 8.6 - Reactivation on top-up
1. Add funds to the client again.
2. Run cron.php.
3. The server is UNSUSPENDED and one hour is charged.
4. The client receives the "Reactivated" email.

### Test 8.7 - Termination after grace period
1. With the server suspended, do NOT add funds.
2. Wait beyond "Termination Grace Hours" (or temporarily set it to 0 for
   testing, then run cron.php).
3. The server is PERMANENTLY DELETED from Virtualizor and marked Terminated.
4. The client receives the "Terminated" email.
5. Logs tab shows a "terminate" entry.
   (Remember to set grace hours back to your real value after testing.)

### Test 8.8 - Instant client cancellation
1. With an active hourly server, log in as the client.
2. Client Area > Services > select the server > Request Cancellation.
3. The server is deleted INSTANTLY (no waiting), and billing stops.
4. Logs tab shows a "client_terminate" entry.

---

## 9. HOW CLIENTS USE THE SYSTEM

Explain this flow to your customers (or put it on your website):

STEP 1 - Add Funds
   Client logs in, goes to:
       Billing > Add Funds (clientarea.php?action=addfunds)
   They add credit using any available payment gateway.

STEP 2 - Order an Hourly Server
   Client goes to your VPS order page.
   They must have at least the minimum required credit (e.g. 24 hours worth)
   or checkout will be blocked with a clear message.

STEP 3 - Server is Created
   After ordering, the server is provisioned via Virtualizor.
   The first hour is charged immediately from their credit.

STEP 4 - Ongoing Hourly Billing
   Every hour, one hourly rate is deducted from their credit balance.
   They can see each deduction in:
       Billing > (credit history / transactions)

STEP 5 - Keep Credit Topped Up
   If credit gets low, they receive a warning email.
   They should add funds before it runs out.

STEP 6 - If Credit Runs Out
   The server is suspended immediately.
   They receive a suspension email.
   If they add funds within the grace period, the server is reactivated.
   If not, the server is PERMANENTLY DELETED after the grace period.

STEP 7 - Stopping a Server
   To stop paying, the client requests cancellation from their service page.
   The server is deleted instantly and no further hours are charged.

---

## 10. TROUBLESHOOTING

PROBLEM: Activation fails with a database error.
FIX: Ensure your DB user has CREATE TABLE privileges. Check the WHMCS
     Activity Log (Logs > Activity Log) for the exact error.

PROBLEM: Cron runs but no charges happen.
FIX: 1) Confirm products are "Enabled" with a rate > 0 in Product Rates.
     2) Confirm servers appear in the "Active Servers" tab.
     3) Check Logs tab for "error" entries.

PROBLEM: "Cron Status" never updates.
FIX: 1) Run cron.php manually via SSH and read the output/errors.
     2) Verify the PHP path and WHMCS path in your crontab are correct.
     3) Ensure init.php is reachable (path in cron.php is relative:
        ../../../init.php from the module folder).

PROBLEM: Clients are double-charged.
FIX: Set the product's recurring price to 0 / billing cycle to Free or
     One Time. This module handles all charging; WHMCS must not invoice it.

PROBLEM: Emails not received.
FIX: Verify the 4 Email Templates exist with the EXACT unique names and
     are of type "Product/Service".

PROBLEM: Server suspends but is not deleted after grace period.
FIX: Confirm "Termination Grace Hours" is set, and the cron keeps running.
     The grace timer starts from the "Suspended At" timestamp.

PROBLEM: Checkout is not blocked for low-credit clients.
FIX: The client must be logged in (or in cart user session) so WHMCS knows
     their credit. Guest checkout cannot validate credit before account
     creation; require login before ordering hourly products.

---

END OF GUIDE
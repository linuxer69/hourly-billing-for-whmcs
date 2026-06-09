# Hourly Billing for WHMCS

A free WHMCS addon for hourly / pay-as-you-go billing.

The module lets you assign hourly rates to WHMCS products and charge clients from their WHMCS credit balance. It was originally built for hourly VPS services, but it can be used with other WHMCS product types as well.

[![WHMCS 8.x](https://img.shields.io/badge/WHMCS-8.x-blue?style=flat-square)](https://whmcs.com)
[![PHP 7.4+](https://img.shields.io/badge/PHP-7.4%2B-purple?style=flat-square)](https://php.net)
[![MIT License](https://img.shields.io/badge/License-MIT-green?style=flat-square)](LICENSE)
[![Free](https://img.shields.io/badge/Price-FREE-brightgreen?style=flat-square)](https://tlfhost.com/hourllyblingwhmcs.html)

Project page:  
https://tlfhost.com/hourllyblingwhmcs.html

Issues:  
https://github.com/linuxer69/hourly-billing-for-whmcs/issues

Donation page:  
https://nowpayments.io/donation/tlfhost

---

## Important Note

This is an early public release.

Please do not install it directly on a production WHMCS billing system before testing it carefully. Billing modules can affect client credit, service suspension, and termination, so it is strongly recommended to test everything first in a staging or lab WHMCS installation.

If you find bugs, missing cases, or logic that can be improved, please open an issue or submit a pull request.

---

## Why This Exists

WHMCS handles monthly, quarterly, and yearly billing very well, but it does not provide a simple built-in hourly billing flow.

We needed hourly billing for VPS-style services, where a client can add credit and only pay for the time they actually use. This addon was built for that use case and is now shared publicly for other WHMCS users and hosting providers who want to test or improve this type of billing.

---

## Features

### Billing

- Hourly billing using the WHMCS client credit balance
- Per-product hourly rates
- Minimum credit check before ordering
- First hour can be charged when the service becomes active
- Works with WHMCS products that are enabled inside the addon

### Automation

- Suspend service when the client does not have enough credit
- Optional termination after a configurable grace period
- Reactivate suspended services after the client adds enough credit
- Register existing eligible services for hourly tracking

### Notifications

The module can create and use email templates for:

- Low balance warning
- Service suspension
- Service reactivation
- Service termination

### Client Area

Clients can see:

- Current credit balance
- Hourly burn rate
- Estimated hours remaining
- Hourly services
- Status and usage information

### Admin Area

Admins can manage and review:

- Product hourly rates
- Enabled / disabled hourly products
- Active hourly services
- Suspended services
- Billing logs
- Basic dashboard statistics

### Developer Notes

- Hook-based WHMCS addon structure
- Uses WHMCS database tables together with module-specific tables
- Source code is available for review and improvement
- Pull requests and bug reports are welcome

---


---

## Requirements

| Requirement | Recommended Version |
|------------|---------------------|
| WHMCS | 8.x |
| PHP | 7.4 or newer |
| MySQL / MariaDB | WHMCS-supported version |
| WHMCS Cron | Working correctly |

Tested mainly on WHMCS 8.3+. Other WHMCS 8.x versions may work, but should be tested before production use.

---

## Installation

### 1. Upload the module

Upload the `hourly_billing` folder to:

```text
/modules/addons/hourly_billing/
```

Your final path should look like this:

```text
/modules/addons/hourly_billing/hourly_billing.php
/modules/addons/hourly_billing/hooks.php
/modules/addons/hourly_billing/lib/
```

### 2. Activate the addon

In WHMCS admin:

```text
System Settings → Addon Modules
```

Find:

```text
Hourly Billing
```

Click **Activate**.

Then click **Configure** and allow access for the required admin role, usually **Full Administrator**.

### 3. Configure module settings

Go to:

```text
System Settings → Addon Modules → Hourly Billing → Configure
```

Set the values according to your test environment.

### 4. Set product hourly rates

Go to:

```text
Addons → Hourly Billing → Product Rates
```

For each product you want to bill hourly:

1. Enter the hourly rate
2. Enable hourly billing for that product
3. Save changes

Example hourly rate:

```text
0.02
```

### 5. Check WHMCS cron

Make sure your WHMCS cron is working.

Example:

```cron
*/5 * * * * php /home/YOUR_USER/public_html/crons/cron.php
```

Your actual cron path may be different depending on your WHMCS installation.

---

## Configuration

| Setting | Default | Description |
|--------|---------|-------------|
| Minimum Hours Required | 24 | Minimum amount of credit, calculated in hours, required before ordering |
| Termination Grace Hours | 2 | How long to wait after suspension before termination |
| Low Balance Warning Hours | 6 | Send warning when estimated remaining credit is below this value |
| Enable Logging | Yes | Log billing actions for debugging and review |

---

## How It Works

Basic flow:

```text
WHMCS cron runs
│
├── Check hourly services
│
├── For active services:
│   ├── If client has enough credit:
│   │   └── Deduct hourly rate
│   │
│   └── If client does not have enough credit:
│       └── Suspend service
│
├── For suspended services:
│   ├── If client added enough credit:
│   │   └── Reactivate service
│   │
│   └── If grace period expired:
│       └── Terminate service
│
└── Write logs and send notifications where needed
```

The module uses the client’s WHMCS credit balance. It does not replace WHMCS invoices, gateways, or the normal WHMCS client system.

---

## File Structure

```text
hourly_billing/
├── hourly_billing.php
├── hooks.php
├── lib/
│   ├── BillingEngine.php
│   ├── Database.php
│   ├── Helper.php
│   └── ServerManager.php
└── templates/
    ├── clientarea.tpl
    └── admin/
        ├── dashboard.tpl
        ├── rates.tpl
        └── logs.tpl
```

### Main files

| File | Purpose |
|------|---------|
| `hourly_billing.php` | Main WHMCS addon module file |
| `hooks.php` | WHMCS hook logic |
| `lib/BillingEngine.php` | Core hourly billing logic |
| `lib/Database.php` | Database install and queries |
| `lib/Helper.php` | Utility/helper functions |
| `lib/ServerManager.php` | Suspend, terminate, and reactivate logic |
| `templates/clientarea.tpl` | Client area template |

---

## FAQ

### Is this module free?

Yes. The module is currently released for free.

### Is it open source?

Yes. The source code is available in this repository. Please check the `LICENSE` file for exact license terms.

### Is it production ready?

This is an early public release. It should be tested carefully in a staging or lab WHMCS environment before using it in production.

### Does it work with any WHMCS product?

It is designed to work with WHMCS products that you enable inside the addon. Different product types should be tested before real usage.

### What happens when client credit runs out?

The service can be suspended when the client does not have enough credit to cover the next billing period. Depending on configuration, it may be terminated after the grace period.

### Can a client reactivate a suspended service?

Yes, if the module detects enough credit after top-up, the service can be reactivated automatically.

### Does it support multiple hourly products?

Yes. Each product can have its own hourly rate.

### What currency does it use?

It uses the WHMCS client credit balance and your WHMCS currency setup.

### What if cron does not run?

Hourly billing depends on cron. Make sure WHMCS cron is configured and running correctly. If cron is delayed or not running, billing actions may also be delayed.

### Does it send email notifications?

Yes. The module creates email templates for low balance, suspension, reactivation, and termination notices.

---

## Testing Checklist

Before using this on a live WHMCS installation, it is recommended to test:

- Module activation
- Table creation
- Product rate saving
- Order flow
- Credit deduction
- Low balance warning
- Auto suspension
- Top-up and reactivation
- Grace period termination
- Client area output
- Admin logs
- Cron behavior
- Email template delivery

Use a test client account and a test product first.

---

## Contributing

Contributions are welcome.

A simple contribution flow:

```bash
git clone https://github.com/linuxer69/hourly-billing-for-whmcs.git
cd hourly-billing-for-whmcs
git checkout -b my-change
```

After making changes:

```bash
git add .
git commit -m "Describe your change"
git push origin my-change
```

Then open a pull request.

You can also help by:

- Reporting bugs
- Testing with different WHMCS versions
- Improving documentation
- Reviewing billing logic
- Suggesting safer edge-case handling
- Improving templates and UI

Before opening a new issue, please check existing issues:

https://github.com/linuxer69/hourly-billing-for-whmcs/issues

---

## Support

This is a free community release and is provided as-is.

| Type | Link |
|------|------|
| Bug reports | https://github.com/linuxer69/hourly-billing-for-whmcs/issues |
| Feature requests | https://github.com/linuxer69/hourly-billing-for-whmcs/issues |
| Project page | [https://tlfhost.com/hourllyblingwhmcs.html](https://tlfhost.com/programming/whmcs-hourly-billing-module/) |
| Website | https://tlfhost.com |

For now, GitHub Issues is the preferred place for bug reports and technical feedback.

---

## Other Tools

We also maintain a few small tools that may be useful for developers and hosting users:

TLFHost Tools:  
https://tools.tlfhost.com/

Temporary file upload service:  
https://tmpup.site/

---

## Donate

This module is free.

If it helps you or your business, an optional donation is appreciated and helps us continue improving it.

[Donate with Crypto](https://nowpayments.io/donation/tlfhost)

You can also support the project by reporting bugs, sharing feedback, or contributing improvements.

---

## License

MIT License  
Copyright (c) 2026 TLFHost

See the [LICENSE](LICENSE) file for the full license text.

---

Built and maintained by TLFHost.

Website:  
https://tlfhost.com

Project page:  
[[(https://tlfhost.com/programming/whmcs-hourly-billing-module/)
](https://tlfhost.com/programming/whmcs-hourly-billing-module/)](https://tlfhost.com/programming/whmcs-hourly-billing-module/)
GitHub Issues:  
https://github.com/linuxer69/hourly-billing-for-whmcs/issues

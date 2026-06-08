# ⏱️ Hourly Billing for WHMCS

**Free, open-source hourly (pay-as-you-go) billing addon for WHMCS.**
Clients add credit — pay only for the hours they actually use.

[![WHMCS 8.x](https://img.shields.io/badge/WHMCS-8.x-blue?style=flat-square)](https://whmcs.com)
[![PHP 7.4+](https://img.shields.io/badge/PHP-7.4%2B-purple?style=flat-square)](https://php.net)
[![MIT License](https://img.shields.io/badge/License-MIT-green?style=flat-square)](LICENSE)
[![Free](https://img.shields.io/badge/Price-FREE-brightgreen?style=flat-square)](https://tlfhost.com/hourllyblingwhmcs.html)

🌐 [Project Page](https://tlfhost.com/hourllyblingwhmcs.html) | 📦 [Installation](#-installation) | ⚙️ [Configuration](#-configuration) | 🐛 [Issues](https://github.com/linuxer69/hourly-billing-for-whmcs/issues) | 💖 [Donate](https://nowpayments.io/donation/tlfhost)

---

## 📌 Table of Contents

- [Why This Exists](#-why-this-exists)
- [Features](#-features)
- [Requirements](#-requirements)
- [Installation](#-installation)
- [Configuration](#-configuration)
- [How It Works](#-how-it-works)
- [File Structure](#-file-structure)
- [FAQ](#-faq)
- [Contributing](#-contributing)
- [Support](#-support)
- [Donate](#-donate)
- [License](#-license)

---

## 💡 Why This Exists

WHMCS handles monthly/annual billing well — but has **no built-in hourly billing**.

We run an hourly VPS service at [TLFHost](https://tlfhost.com) and needed a real
pay-as-you-go solution. After building it for ourselves, we decided to release it
**free and open source** for the whole WHMCS community.

---

## ✨ Features

### 💰 Billing
- True **pay-as-you-go** hourly billing using WHMCS native credit balance
- **Per-product hourly rates** — different rate for each product
- **Minimum credit check** at checkout
- First hour charged immediately on activation

### 🤖 Automation
- **Auto-suspend** when credit runs out
- **Auto-terminate** after configurable grace period
- **Auto-reactivate** when client tops up balance
- **Auto-register** existing services without manual setup

### 📧 Notifications
- Low balance warning email
- Suspension notification
- Reactivation confirmation
- Termination notice

### 📊 Dashboard
- **Client area page** — live balance, burn rate, hours remaining
- Search and filter by status (Active / Suspended / Terminated)
- Sort by product, rate, hours used, total spent
- **Admin dashboard** — statistics, active services, revenue
- Full action log for every billing event

### 🔧 Developer Friendly
- Works with **any WHMCS product type**
- Clean hook-based architecture
- MIT licensed — modify and redistribute freely

---

## 📸 Screenshots

![Admin Dashboard](screenshots/admin-dashboard.png)
![Product Rates](screenshots/product-rates.png)
![Client Area](screenshots/client-area.png)

---

## 🛠️ Requirements

| Requirement | Version |
|-------------|---------|
| WHMCS | 8.0 or higher |
| PHP | 7.4 or higher |
| MySQL | 5.7 or higher |
| WHMCS Cron | Every 5 minutes recommended |

---

## 🚀 Installation

### Step 1 — Upload

Upload the `hourly_billing` folder to:

    /modules/addons/hourly_billing/

### Step 2 — Activate

1. Go to **WHMCS Admin → System Settings → Addon Modules**
2. Find **Hourly Billing** and click **Activate**
3. Click **Configure** and set access role to **Administrator**

### Step 3 — Set Product Rates

1. Go to **Addons → Hourly Billing → Product Rates**
2. Find your product and enter hourly rate (e.g. 0.02)
3. Toggle **Enabled** and Save

### Step 4 — Verify Cron

    */5 * * * * php /home/YOUR_USER/public_html/crons/cron.php

Done! 🎉

---

## ⚙️ Configuration

Go to: **WHMCS Admin → System Settings → Addon Modules → Hourly Billing → Configure**

| Setting | Default | Description |
|---------|---------|-------------|
| Minimum Hours Required | 24 | Minimum credit in hours needed to order |
| Termination Grace Hours | 2 | Hours after suspension before termination |
| Low Balance Warning Hours | 6 | Warn client when credit drops below this |
| Enable Logging | Yes | Log all billing events |

---

## 🔄 How It Works

    Every Hour (via Cron):
    ├── For each Active service:
    │   ├── Credit OK  → Deduct hourly rate ✅
    │   └── Credit low → Suspend service ⏸️
    │                    └── After grace period → Terminate 🗑️
    │
    ├── For each Suspended service:
    │   └── Client topped up? → Reactivate 🔄
    │
    └── Send notifications (low balance / suspended / terminated)

---

## 📁 File Structure

    hourly_billing/
    ├── hourly_billing.php        # Main addon file (admin panel)
    ├── hooks.php                 # All WHMCS hooks
    ├── lib/
    │   ├── BillingEngine.php     # Core hourly billing logic
    │   ├── Database.php          # Database queries
    │   ├── Helper.php            # Utility functions
    │   └── ServerManager.php     # Suspend / terminate / reactivate
    └── templates/
        ├── clientarea.tpl        # Client area page
        └── admin/
            ├── dashboard.tpl     # Admin dashboard
            ├── rates.tpl         # Product rates
            └── logs.tpl          # Billing logs

---

## ❓ FAQ

**Does it work with any product type?**
Yes. Any WHMCS product can have an hourly rate assigned.

**What happens if the cron misses a few hours?**
The billing engine charges for all missed hours on the next cron run.

**What currency does it use?**
Your WHMCS default currency.

**What happens when credit runs out?**
Service is suspended immediately. After the grace period it is terminated.

**Can clients reactivate a suspended server?**
Yes — add credit and the module reactivates automatically on next cron.

**Does it send emails?**
Yes — low balance, suspension, reactivation, and termination notices.

**Compatible with WHMCS 8.x?**
Yes. Tested on WHMCS 8.3+.

---

## 🤝 Contributing

Contributions welcome!

1. Fork the repo
2. Create your branch: git checkout -b feature/my-feature
3. Commit: git commit -m 'Add my feature'
4. Push: git push origin feature/my-feature
5. Open a Pull Request

Check existing [issues](https://github.com/linuxer69/hourly-billing-for-whmcs/issues) before opening a new one.

---

## 🆘 Support

This is a free, community-driven module provided **as-is**.

| Type | Link |
|------|------|
| 🐛 Bug reports | [GitHub Issues](https://github.com/linuxer69/hourly-billing-for-whmcs/issues) |
| 💡 Feature requests | [GitHub Issues](https://github.com/linuxer69/hourly-billing-for-whmcs/issues) |
| 📖 Project page | [tlfhost.com/hourllyblingwhmcs.html](https://tlfhost.com/hourllyblingwhmcs.html) |
| 🌐 Website | [tlfhost.com](https://tlfhost.com) |

Support is via GitHub Issues only.
For commercial support contact us at [tlfhost.com](https://tlfhost.com).

---

## 💖 Donate

This module is free and always will be.
If it helps your business, consider a small crypto donation:

[![Donate with Crypto](https://nowpayments.io/images/embeds/donation-button-black.svg)](https://nowpayments.io/donation/tlfhost)

Or simply keep the **"Powered by TLFHost"** footer visible. 🙏

---

## 📄 License

MIT License — Copyright (c) 2026 [TLFHost](https://tlfhost.com)

See [LICENSE](LICENSE) for full text.

---

Made with ❤️ by [TLFHost](https://tlfhost.com) — Hourly VPS & Dedicated Servers
[🌐 Website](https://tlfhost.com) | [💖 Donate](https://nowpayments.io/donation/tlfhost) | [🐛 Issues](https://github.com/linuxer69/hourly-billing-for-whmcs/issues)
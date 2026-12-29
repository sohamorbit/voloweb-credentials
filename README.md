# VoloWeb Credentials · Certificate Generator & Verification

<p align="center">
  <a href="https://voloweb.io/">
    <picture>
      <source media="(prefers-color-scheme: dark)" srcset="docs/assets/footer-voloweb-v1.webp">
      <img src="docs/assets/voloweb.webp" alt="VoloWeb" width="340">
    </picture>
  </a>
</p>

<p align="center">
  <strong>Design PDF certificates, issue them in batches and verify them with a QR code.</strong><br>
  A self-hosted Laravel application for internship programs, training teams and HR departments.
</p>

<p align="center">
  <a href="https://github.com/sohamorbit/voloweb-credentials/releases/latest"><img alt="Latest release" src="https://img.shields.io/github/v/release/sohamorbit/voloweb-credentials?color=6D38DB&amp;style=flat-square"></a>
  <a href="https://github.com/sohamorbit/voloweb-credentials/commits/main/"><img alt="Last commit" src="https://img.shields.io/github/last-commit/sohamorbit/voloweb-credentials?color=5264CA&amp;style=flat-square"></a>
  <a href="docs/install.md"><img alt="PHP 8.3 or newer" src="https://img.shields.io/badge/PHP-8.3%2B-6651AE?style=flat-square&amp;logo=php&amp;logoColor=white"></a>
  <a href="LICENSE"><img alt="MIT license" src="https://img.shields.io/github/license/sohamorbit/voloweb-credentials?color=16836E&amp;style=flat-square"></a>
  <a href="https://github.com/sohamorbit/voloweb-credentials/issues"><img alt="Open issues" src="https://img.shields.io/github/issues-raw/sohamorbit/voloweb-credentials?color=AE486A&amp;style=flat-square"></a>
</p>

<p align="center">
  <a href="https://demo.myvoloweb.com/"><img src="docs/assets/live-demo.svg" alt="Open the live certificate verification demo" width="174" height="42"></a>
</p>

<p align="center">
  <a href="https://github.com/sohamorbit/voloweb-credentials/releases/download/v0.4.3/Credentials-Community-v0.4.3-Installer.zip"><strong>Download installer</strong></a>
  &nbsp; · &nbsp; <a href="https://voloweb.io/docs/">Online documentation</a>
  &nbsp; · &nbsp; <a href="docs/README.md">GitHub handbook</a>
  &nbsp; · &nbsp; <a href="#features-and-screenshots">View screenshots</a>
  &nbsp; · &nbsp; <a href="https://github.com/sohamorbit/voloweb-credentials/issues">Get help</a>
</p>

## 📝 Overview

When an internship ends, HR can record the dates, projects and skills, then prepare a draft for an authorized issuer to review. Approval produces a PDF with a unique ID and QR code. An employer can scan the code to check the current status on your own domain.

You choose which project details appear publicly. Visitors need the certificate ID or verification link. They cannot browse a list of recipients. Offer letters, agreements and staff records stay private.

| Issuer dashboard | Public verification portal |
| :---: | :---: |
| [![Administrator dashboard showing issuance and verification activity](docs/assets/screens/dashboard.png)](docs/assets/screens/dashboard.png) | [![Public portal with certificate ID lookup and QR scanning](docs/assets/screens/portal.png)](docs/assets/screens/portal.png) |

## 🚀 Getting started

> [!TIP]
> For cPanel or manual installation, choose the **[Community installer ZIP](https://github.com/sohamorbit/voloweb-credentials/releases/download/v0.4.3/Credentials-Community-v0.4.3-Installer.zip)** from the release assets. It includes PHP dependencies and compiled frontend files. The Community edition requires no license key, subscription, Docker or running Node.js server.

Already running Community v0.4.2? Follow the [v0.4.3 update guide](docs/maintenance.md#update-community-from-v042-to-v043) to keep your existing data and application key.

### 🖥️ One-command VPS setup

Use a **fresh, dedicated Ubuntu 24.04 LTS VPS** with SSH and sudo. Point your portal domain to the server and allow inbound TCP ports 80 and 443. Keep this command off hosting panels, billing servers and machines that already run websites.

[Review the installer](https://github.com/sohamorbit/voloweb-credentials/blob/69d12378c61660f0078dfbb4382355e50e4b2030/install-vps.py) before running it as root. Paste this line into your SSH terminal.

```sh
curl -fsSL https://raw.githubusercontent.com/sohamorbit/voloweb-credentials/69d12378c61660f0078dfbb4382355e50e4b2030/install-vps.py | sudo python3 -I -
```

Confirm your domain, enter your organization and first administrator details, and follow the HTTPS prompts. Setup installs Apache, PHP 8.3-FPM and MariaDB, checks the Community ZIP, creates the portal and schedules its worker. Sign in at the URL printed at the end.

[Prerequisites, paths and recovery](docs/vps.md#one-command-installation-on-ubuntu-2404) · [Manual VPS setup](docs/vps.md#1-prepare-a-separate-site)

### 📦 Requirements for manual installation

- PHP **8.3 or newer** for the website and command line, with the [required extensions](docs/install.md#check-your-hosting).
- HTTPS, Apache-compatible URL rewriting and an empty site folder.
- A dedicated MySQL or MariaDB database and a private directory outside all web roots.
- One cron job running every minute. Configure [SMTP](docs/email.md) for outgoing email.

### 🛠️ Install on cPanel

1. Create an empty database and assign a dedicated database user. Select PHP 8.3 or newer for the portal domain.
2. Extract the [installer ZIP](https://github.com/sohamorbit/voloweb-credentials/releases/download/v0.4.3/Credentials-Community-v0.4.3-Installer.zip) into the empty web folder. Remove the uploaded ZIP after extraction.
3. Open `https://your-domain.example/install.php`. Download the [site approval file](docs/approval.md), upload it beside `install.php` and return to the same browser.
4. Enter the database details, confirm the private application path and create the first administrator.
5. Copy the [cron command](docs/cron.md) from the finish screen. Sign in at `/login` and [enable two-factor authentication](docs/access.md#protect-your-account).

| Hosting checks | Database connection | First administrator |
| :---: | :---: | :---: |
| [![Server checks and approval file](docs/assets/screens/check.png)](docs/assets/screens/check.png) | [![Database settings and private folder options](docs/assets/screens/database.png)](docs/assets/screens/database.png) | [![Organization and first administrator setup](docs/assets/screens/administrator.png)](docs/assets/screens/administrator.png) |

[Full cPanel walkthrough](docs/install.md) · [VPS installation](docs/vps.md) · [Managed Cloud activation](docs/cloud.md) · [Build from source](CONTRIBUTING.md)

> [!IMPORTANT]
> Use the installer on an empty site. For a working portal, [back up the database, private files and application key](docs/maintenance.md) before planning an update.

<a name="features-and-screenshots"></a>

## ✨ Features and screenshots

Select any screenshot to open it at full size. The examples use a fictional organization.

### 🎨 Certificate templates and branding

Start with a built-in design or upload a background. Drag the recipient name, issue date, signature and QR code into place. Choose A4 portrait, landscape or a custom size, then check the layout in a PDF or PNG proof.

| Template gallery | Visual editor | Portal branding |
| :---: | :---: | :---: |
| [![Reusable certificate designs](docs/assets/screens/gallery.png)](docs/assets/screens/gallery.png) | [![Certificate editor with position and typography controls](docs/assets/screens/designer.png)](docs/assets/screens/designer.png) | [![Logo, colour and homepage options](docs/assets/screens/branding.png)](docs/assets/screens/branding.png) |

[Design a certificate](docs/templates.md) · [Customize your portal](docs/branding.md) · [Manage signatories](docs/signatures.md)

### 🏆 Individual and bulk issuance

Prepare a single certificate in five steps, or import up to **500 new recipients** in a CSV file. Preview the public details and check for duplicate IDs before approval. If a name needs correcting, reissue the certificate and keep the previous version in its history.

| Project visibility | Certificate preview | CSV import |
| :---: | :---: | :---: |
| [![Project details and public visibility controls](docs/assets/screens/projects.png)](docs/assets/screens/projects.png) | [![An internship certificate draft beside its content fields](docs/assets/screens/content.png)](docs/assets/screens/content.png) | [![Batch import with template and signatory selection](docs/assets/screens/bulk.png)](docs/assets/screens/bulk.png) |

[Issue your first certificate](docs/issue.md) · [Prepare a CSV batch](docs/bulk.md) · [Correct or revoke a certificate](docs/issue.md#correct-or-revoke)

### 🔎 QR verification and analytics

Scan a printed QR code, upload a QR image or enter the full certificate ID. The result shows whether the record is valid, expired, revoked or replaced. Recipients can share an approved credential on LinkedIn. Administrators can review daily verification requests by date range.

| Verification analytics | Team access |
| :---: | :---: |
| [![Verification requests and issuance counts by date](docs/assets/screens/analytics.png)](docs/assets/screens/analytics.png) | [![Staff accounts and role assignment](docs/assets/screens/team.png)](docs/assets/screens/team.png) |

[Check a credential](docs/verification.md) · [Assign staff roles](docs/access.md#choose-a-role)

### 💼 HR profiles and private offer letters

Track onboarding, attendance, assignments and reviews. Send a candidate an expiring invitation to review an offer. After email verification, the candidate can decline or accept with a typed, uploaded or drawn signature. HR can check the signed PDF against its saved hash.

| People directory | HR contact profile | Letters and agreements |
| :---: | :---: | :---: |
| [![Private directory of interns, employees and HR staff](docs/assets/screens/people.png)](docs/assets/screens/people.png) | [![HR contact details and account linking](docs/assets/screens/profile.png)](docs/assets/screens/profile.png) | [![Private offer letters, experience letters and NDA records](docs/assets/screens/letters.png)](docs/assets/screens/letters.png) |

[Manage HR profiles](docs/hr.md) · [Review and sign an offer](docs/offers.md) · [Enable optional modules](docs/access.md#enable-a-module)

### 📧 Email and delivery tracking

Set up a sender for each team, test it with a mailbox you control and enable live delivery when ready. Use message history to investigate a failed delivery without issuing a second certificate.

| Communication Center | Sender identities | Message composer |
| :---: | :---: | :---: |
| [![Delivery queue and recent messages](docs/assets/screens/mail.png)](docs/assets/screens/mail.png) | [![Sender addresses and verification state](docs/assets/screens/identities.png)](docs/assets/screens/identities.png) | [![Compose a message with a template and delivery options](docs/assets/screens/compose.png)](docs/assets/screens/compose.png) |

[Connect SMTP](docs/email.md#connect-smtp) · [Test a sender](docs/email.md#test-the-sender) · [Trace a message](docs/email.md#trace-a-message)

## ❓ Need help?

Start with the [troubleshooting guide](docs/troubleshooting.md) or [download the offline handbook](https://github.com/sohamorbit/voloweb-credentials/releases/download/v0.4.3/VoloWeb-Credentials-Docs-v0.4.3.zip) and open `docs/index.html`.

If you have terminal access, run these checks in the private application folder to review the PHP version and portal configuration without sending email.

```sh
php -v
php artisan credentials:check
```

For a reproducible bug, [open an issue](https://github.com/sohamorbit/voloweb-credentials/issues/new) with the release, PHP version and steps to reproduce. Keep personal records, passwords, application keys, invitation links and signatures out of public issues.

## 👥 Contributors

Maintained by [VoloWeb](https://voloweb.io/) · [@sohamorbit](https://github.com/sohamorbit) · [All contributors](https://github.com/sohamorbit/voloweb-credentials/graphs/contributors)

Contributions are welcome. The [developer guide](CONTRIBUTING.md) covers local setup, tests, building the installer and updating the illustrated handbook.

## 🙏 Acknowledgments and license

Built with Laravel, Blade, Tailwind CSS and Alpine.js. Dompdf renders certificates, BaconQrCode generates the QR codes and jsQR reads them in the browser.

VoloWeb Credentials Community is available under the [MIT License](LICENSE). See [third-party notices](THIRD-PARTY.md) for the licenses of bundled libraries, fonts and icons.

<p align="center"><a href="https://voloweb.io/"><strong>voloweb.io</strong></a> &nbsp; · &nbsp; <a href="https://voloweb.io/docs/">Documentation</a> &nbsp; · &nbsp; <a href="https://github.com/sohamorbit/voloweb-credentials/releases">Releases</a></p>

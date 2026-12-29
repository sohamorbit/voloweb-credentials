[Read on VoloWeb](https://voloweb.io/docs/)

# VoloWeb Credentials – Certificate Generator & Verification System

Generate certificates, verify them with QR codes and manage private HR documents. Select the guide that matches your hosting.

[![Open the live certificate verification demo](assets/live-demo.svg)](https://demo.myvoloweb.com/)

## Choose your setup

| Where you host | Start here |
| --- | --- |
| VoloWeb managed service | [Activate your cloud portal](cloud.md) |
| Your own shared hosting | [Install on cPanel](install.md) |
| A dedicated virtual server | [Install on a VPS](vps.md) |
| A GitHub checkout | [Build the Community installer](development.md) |

## Explore the guides

**Getting started** — [Install on cPanel](install.md) · [Site ownership](approval.md) · [Cloud activation](cloud.md) · [Install on a VPS](vps.md) · [Cron jobs](cron.md)

**Administration** — [Branding & settings](branding.md) · [Team access & modules](access.md) · [Authorized signatures](signatures.md)

**Certificates** — [Template designer](templates.md) · [Issue a certificate](issue.md) · [Bulk issuance](bulk.md) · [Public verification](verification.md)

**HR & communication** — [People & profiles](hr.md) · [Offers & signing](offers.md) · [Email delivery](email.md)

**Resources** — [Backups & updates](maintenance.md) · [Troubleshooting](troubleshooting.md) · [Developer guide](development.md)

## Inside the workspace

Sign in at `/login` on your own portal. **Dashboard** shows issuance and verification activity. Open **Credentials** to work with recipients and templates, or **Library** to manage signatures and categories. The menu reflects your role and the modules your administrator has enabled.

![The administrator dashboard after installing Community with an empty database.](assets/screens/dashboard.png)

The screenshots use a local example organization. Replace `verify.example.test` with your portal address throughout these guides. If your portal lives in a folder, include the folder before paths such as `/login`.

## Help for recipients

**Checking a certificate?** Use the issuing organization’s portal and the ID printed on your document. You can also [scan the QR code](verification.md#scan-a-qr-code).

**Invited to sign an offer?** Follow the private link in your invitation and [verify your email](offers.md#review-and-sign). An offer has no public certificate lookup.

# VoloWeb Credentials – Certificate Generator & Verification System

VoloWeb Credentials is a self-hosted Laravel application for issuing certificates, checking their validity and managing private HR documents. Each installation has its own database, domain, branding and administrator accounts.

Recipients can share a verification link or a QR code. Visitors can look up an exact certificate ID. The public portal has no directory of recipients. Offer letters, acceptance records and HR profiles stay in the authenticated workspace or an invitation-specific signing flow.

## Getting started

For shared hosting, download the [Community installer](https://github.com/sohamorbit/voloweb-credentials/releases/download/v0.4.2/Credentials-Community-v0.4.2-Installer.zip) from [Releases](https://github.com/sohamorbit/voloweb-credentials/releases). The source ZIP is for development. The Community installer verifies site ownership with a file you upload. You do not need a license key or a paid hosting plan from VoloWeb.

[Open the illustrated handbook](docs/README.md). To use the search and image viewer offline, extract the [offline handbook](https://github.com/sohamorbit/voloweb-credentials/releases/download/v0.4.2/VoloWeb-Credentials-Docs-v0.4.2.zip) and open `docs/index.html` in a browser. Keep the `assets` directory beside the HTML files.

| Goal | Guide |
| --- | --- |
| Install a new portal on shared hosting | [Install the standalone ZIP](INSTALL-CODES.md) |
| Confirm site ownership | [Upload the approval file](docs/approval.md) |
| Install on a virtual private server | [VPS setup](docs/vps.md) |
| Activate managed hosting | [Cloud activation](docs/cloud.md) |
| Build the application or run tests | [Developer guide](CONTRIBUTING.md) |
| Review dependency licenses | [Third-party notices](THIRD-PARTY.md) |

The prebuilt installer includes PHP dependencies and compiled frontend assets. The server needs PHP 8.3 or newer, a dedicated MySQL or MariaDB database, HTTPS and a once-per-minute cron job. Node.js is only used during development and builds.

## Installation preview

![VoloWeb Credentials installer with hosting checks and site approval](docs/assets/screens/check.png)

## First sign-in

1. Open `/login` and enable two-factor authentication for the administrator.
2. Open **Settings → Brand and homepage**. Set the organization name, support mailbox, logo, site colours and verification page layout. Use public artwork here. Upload signatures separately under **Authorized signatures**.
3. Set up departments, categories and certificate templates. Create a draft with test details and review its PDF and public fields before issuing it.
4. Open **Modules** to enable the HR workspace or Communication Center. Assign staff roles, configure a sender and test delivery with a mailbox you control before enabling live mail.

## Inside the workspace

[Design a certificate](docs/templates.md) · [Issue a batch from CSV](docs/bulk.md) · [Verify with a QR code](docs/verification.md) · [Manage private offers](docs/offers.md)

![VoloWeb Credentials template editor with the placement controls for a recipient name](docs/assets/screens/designer.png)

## Running the portal

- Use `php artisan credentials:check` from the private application folder to review configuration. The command also checks for an active signature and mail settings. It sends no messages.
- Keep the original application key, private files and database together in a protected backup. Restore them together on an isolated host before replacing a working installation.
- Treat a new-install archive as a fresh deployment. Review migrations and release-specific instructions before updating an existing installation.

## License

The Community application is distributed under the [MIT License](LICENSE). The fonts, libraries and other third-party assets retain their own [license terms](THIRD-PARTY.md).

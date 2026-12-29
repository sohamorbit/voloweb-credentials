[← Handbook](README.md) · [Read on VoloWeb](https://voloweb.io/docs/cloud/)

# Activate VoloWeb Credentials Cloud

Use this guide if you purchased VoloWeb Credentials Cloud. The hosting service prepares your database, application files and scheduled worker. You only need your client account and the domain attached to the service.

## Find the service

Open **Services → My Services** in the VoloWeb client area. Choose **VoloWeb Credentials** and check the domain, status and plan. Paid plans also show their billing cycle and next due date. If setup is still running, wait a few minutes and refresh the service page.

![The service panel before the account owner reveals a code. The example shows a monthly service.](assets/screens/service.png)

## Reveal your activation code

Sign in as the billing account owner. Select **Show activation code**. Copy all 40 characters and keep them private. The code expires 48 hours after installation. Use **Hide code** when finished.

![The same service panel on a phone. The code stays hidden until the owner requests it.](assets/screens/service-mobile.png)

## Create the first administrator

1. Open the HTTPS address shown under **Set up your portal** in a separate tab. For example, use `https://verify.example.test/activate` with your own domain.
2. Enter the one-time code, organization name, website and public support email.
3. Enter your administrator name and private email address. Choose a unique password of at least 12 characters and confirm it.
4. Select **Create administrator**. Sign in on the new portal. The code can only create the first administrator once.

![The portal activation form separates the public support mailbox from the private administrator address.](assets/screens/cloud.png)

## Check your portal

Use [Branding and settings](branding.md) to set your own logo and colours. Enable [two-factor authentication](access.md) and test a private draft before issuing a real certificate.

## If the code is unavailable

If setup has finished, go to `/login` on your portal. If you see **expired**, **needs attention** or a persistent connection error, contact VoloWeb support with your domain and service number. Keep codes and passwords out of tickets. Staff accounts and administrators viewing a client account on your behalf cannot reveal your code.

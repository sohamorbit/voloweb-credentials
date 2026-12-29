[← Handbook](README.md) · [Read on VoloWeb](https://voloweb.io/docs/troubleshooting/)

# Troubleshooting

Choose the symptom you see. Before retrying an action, check whether a record was saved, an invitation was sent or a document was already signed.

## Site approval is missing

Download [the approval file](approval.md) and upload it alongside the installer. On a managed plan, [open your cloud service](cloud.md). If installation has finished, use `/login`.

## Routing or database checks fail

**URL routing.** Show hidden files. Check that `.htaccess` was extracted beside `install.php`, your domain uses that folder and the server allows the rewrite rules. In a subfolder, check whether an existing site intercepts the URL.

**Database connection.** Check the full cPanel-prefixed database and user names, host, port, password and privileges. Use an empty, dedicated database for a new install. If setup stopped partway through, preserve the partially initialized database and private directory while you inspect the failure.

## The queue is stuck

Review the cron entry, PHP CLI version, private application path and folder permissions. In the private folder, run `php artisan credentials:check`. A **CHECK** for SMTP or a signature can appear on a fresh system until you configure those items. See [Cron jobs](cron.md).

## I cannot issue a certificate

Check your [role](access.md#choose-a-role), active signatory, category, required email, description and issue date. Internships also need completed dates and **Completed** status. The saved draft must match the revision you reviewed.

If a draft changed, reopen it from **All credentials** and check its history. Compare changes before saving again. Use [Approve and issue](issue.md#approve-and-issue) only after reviewing the current proof.

## The offer email did not arrive

- **Approved** alone leaves the invitation unsent. Check whether **Send invitation** was used.
- A connection test checks the login. Verify receipt of the sender-specific test and [enable live mail](email.md#enable-live-delivery) when authorized.
- Check the recipient address and provider delivery log. If the message was accepted, check spam and any mailbox rules.
- For an expired code, request a fresh one in the same browser. A replacement invitation closes the older link.

## A signed PDF will not open

Preserve the offer, receipt, original file, encrypted storage and matching backup. If the status shows **Signed**, use **Check signed PDF**. Ask an authorized administrator to review the private application log and confirm the original key and storage are intact. Avoid regenerating a signed file or requesting another signature to repair a download.

## Get help safely

Record the application version, action, time with timezone, HTTP status and a short redacted error. Use the organization’s support address. Never attach complete logs, passwords, codes, signing links, private PDFs, applicant information or a copy of `.env`.

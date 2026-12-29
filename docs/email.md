[← Handbook](README.md) · [Read on VoloWeb](https://voloweb.io/docs/email/)

# Set up email delivery

Configure outgoing email, test each official sender and check the queue before enabling live delivery. Use a mailbox you control for testing.

## Choose the sending path

**Basic portal mail.** Open **Settings → Authenticated SMTP**. Enter the provider hostname, port, encryption, verified sender address and login. Save the settings and test a message from a saved draft when available.

**Communication Center.** A Super Admin can enable it from **Modules**. Use its **Email settings** for recruitment and internship identities, signing invitations, templates and scheduled mail. Check the current state of each sender on **Overview**.

![Communication Center shows the queue, sender identities and recent messages.](assets/screens/mail.png)

## Connect SMTP

1. In **Communication Center → Email settings → Organization**, confirm your company name, return details and website. Save the changes.
2. Open **SMTP** and choose a shared account or a specific sender account. Use the hostname, username and password supplied by your email provider. Some providers require an application password.
3. Match the provider’s encryption and port. Common pairs are STARTTLS on 587 and implicit TLS on 465. Save the account before testing the connection.

![Email settings include organization details and shortcuts to delivery controls.](assets/screens/senders.png)

![SMTP connection settings. The shared provider shortcut is optional.](assets/screens/smtp.png)

Use **Save for all 5 senders** only if you intend to replace the shared login and change every sender to it. This turns off live email and requires retesting. Keep passwords in your provider’s secure account tools.

## Test the sender

Open **Sender Identities**. Expand **Edit address and routing** for the identity you plan to use. Set the display name, email, reply-to address and account. Replace all example addresses with addresses authorized by your provider.

Save the identity. Choose **Send test to my inbox** and check the actual message, sender and reply-to address. Repeat for each sending identity. A successful SMTP connection alone does not test delivery.

![Sender Identities shows which addresses still need routing and verification.](assets/screens/identities.png)

## Enable live delivery

Inspect **Scheduled emails**, queued messages and workflows. Resolve any mail that should stay unsent. In **Email settings → Notifications**, enable live sending only after receiving the test and confirming authorization. Save settings and check the sender again.

![Notifications includes a separate live delivery switch and receipt confirmation.](assets/screens/notifications.png)

> **This switch affects the whole Communication Center.** Review other staff’s scheduled and queued work first. Keep live sending off in isolated test environments.

## Compose a message

Choose **Compose email**. Select the category, template, authorized sender and recipient. Check the subject, substituted fields and attachments in the preview. Save a draft, test it with your own mailbox, or schedule delivery as appropriate.

![The composer keeps category, template, recipient and delivery choices together.](assets/screens/compose.png)

For an offer requiring acceptance, use [Invite to sign](offers.md#approve-and-invite) in HR. A regular email template does not start the private signing process.

## Trace a message

Check **Sent emails**, **Scheduled emails** and **Delivery logs**. A sent status means the SMTP server accepted the message. Check your provider’s delivery or bounce event for the final result.

If you see “Live email is off or this sender has not passed a test”, verify the exact identity selected on the offer and the Notifications setting. If mail stays queued, check the [one-minute worker](cron.md).

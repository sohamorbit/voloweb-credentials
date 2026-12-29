[← Handbook](README.md) · [Read on VoloWeb](https://voloweb.io/docs/access/)

# Team access and modules

Give each staff member a separate login. Choose the smallest role that covers their duties and secure administrative access before accepting real documents.

## Protect your account

1. Sign in at `/login`. Open **Settings → Account security** or your account menu.
2. Under **Two-factor authentication**, start enrollment. Scan the private code in your authenticator app and confirm with your current password and the six digits from the app.
3. Check that two-factor authentication is active. Test sign-in in a second browser while you still have access to the first session.

Keep the enrollment image and authentication codes private. For a forgotten password, use the password reset option on the sign-in page. This requires a working mail configuration.

## Choose a role

| Role | Use it for |
| --- | --- |
| Super Admin | Organization setup, modules, signatories, staff access and approval of private offers. |
| HR Manager | Intern and employee profiles, private HR work and preparation of internship credentials for review. |
| Certificate Designer | Creating and editing certificate templates. |
| Authorized Issuer | Preparing and approving certificates, batch issuance, exports and revocation. |
| Auditor | Reading issuance records and audit information. |

A staff login, an HR contact and a certificate recipient are different records. Adding a recipient does not give them administrator access.

## Create a staff login

Open **Administration → Team access → New entry**. Enter a name, individual work email, role and unique initial password of at least 12 characters. Confirm the password, mark the account active and choose **Save changes**. Share initial access through a secure channel and have the staff member update their password.

![Team access lists current accounts beside the new staff form.](assets/screens/team.png)

When someone changes jobs, review their role and HR assignments. Deactivate old access while keeping a working Super Admin account. Review **Administration → Audit logs** for unexpected changes.

## Enable a module

Open **Modules** as a Super Admin. Check the current state of **HR workspace** and **Communication Center**. Choose **Enable module** if needed, then review staff permissions before using it.

![Modules shows the installed tools, their current state and staff access.](assets/screens/modules.png)

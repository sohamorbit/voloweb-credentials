[← Handbook](README.md) · [Read on VoloWeb](https://voloweb.io/docs/install/)

# Install on cPanel

Install Community on a new HTTPS domain or in an empty subfolder. The installer includes PHP dependencies and compiled assets. You can finish setup in cPanel without running Node.js.

## Check your hosting

| Requirement | What to check |
| --- | --- |
| Website | HTTPS with a valid certificate, Apache rewrites and a writable, empty document root or subfolder. |
| PHP | Version 8.3 or newer for both the site and command line. Allow at least 128 MB of PHP memory. |
| Extensions | cURL, DOM, Fileinfo, GD with FreeType, mbstring, OpenSSL, PDO MySQL, XML and Zip. |
| Database | A dedicated, empty MySQL or MariaDB database with its own user. |
| Storage | An empty private folder outside every website on the account. Allow room for private uploads, rendered documents and backups. |
| Scheduling | Permission to run one cron job every minute. |

> **Already have a working portal?** Keep the installer away from its files and database. Follow [Backups and updates](maintenance.md) before planning an upgrade.

## 1. Prepare the site

1. In cPanel, open **Domains** and locate the **Document Root** for the domain you want. A separate subdomain, such as `verify.example.test`, makes the folder easier to identify.
2. Check that the destination is empty. If you want `example.test/credentials/`, create an empty `credentials` folder under the correct document root. Keep the main site’s files in place.
3. Select the PHP version for this site and confirm the extensions above. Check HTTPS before entering any credentials.

## 2. Create a database

Open **Databases → Database Wizard**. Some cPanel versions call it **MySQL Database Wizard**.

1. Create a database and record its full name, including the cPanel prefix.
2. Create a new database user with a strong, unique password. Store the password in a password manager.
3. Assign the user to this database and grant **All Privileges** for this database only. Confirm the assignment.

For example, cPanel might display `account_credentials` and `account_portal`. Use the names shown in your own account. See the [cPanel Database Wizard guide](https://docs.cpanel.net/cpanel/databases/database-wizard/) for host-specific screens.

## 3. Upload the installer

Use **Credentials-Community-v0.4.3-Installer.zip**. The source ZIP is for developers. The documentation ZIP contains this handbook.

1. Open **Files → File Manager**, select the empty web folder and choose **Upload**.
2. Select the uploaded installer ZIP and choose **Extract**. Check the destination in the dialog.
3. Enable **Settings → Show Hidden Files (dotfiles)**. Look for `install.php`, `index.php` and `.htaccess` next to one another. Remove the uploaded ZIP once you confirm extraction.

See [cPanel File Manager](https://docs.cpanel.net/cpanel/files/file-manager/) for the upload and extract controls.

## 4. Pass the server check

Open `https://verify.example.test/install.php` with your domain. For a subfolder, use `https://example.test/credentials/install.php`. Enable JavaScript and wait for the checks to finish.

![Download the approval file once your server checks pass.](assets/screens/check.png)

Choose **Download approval file**. [Upload it beside install.php](approval.md) in File Manager. Return to the same browser and choose **Continue to database**.

## 5. Connect the database

Enter the host and port your provider supplied. The usual starting values are `localhost` and `3306`. Enter the full database name, username and database password.

![Database connection fields. Expand Private application folder to check the destination.](assets/screens/database.png)

Expand **Private application folder**. Use the suggested location only if it sits outside every public site. For example, if your site is under `/home/account/public_html/`, a separate `/home/account/credentials-private` may be suitable. Let setup create the final folder. Continue to the administrator step.

## 6. Create the administrator

Enter the organization’s name, website and public support mailbox. Use a personal work mailbox for the first administrator. Choose a unique password of at least 12 characters and confirm it.

![The administrator step separates the public support address from the private sign-in email.](assets/screens/administrator.png)

Choose **Install Credentials** once. Wait for **Your portal is ready**. Save the private path and worker command in your private operations notes before closing the page.

## 7. Confirm installation

- Sign in with the administrator account and open **Dashboard**. A new installation starts empty.
- Check that setup is locked and that `voloweb-approve.txt` and `setup-package.php` have disappeared from the web folder. Keep `portal-location.php` in place.
- [Configure the cron job](cron.md), [secure your account](access.md) and [set your branding](branding.md).

If a step fails, keep your private folder and database intact. Use the [troubleshooting guide](troubleshooting.md) to identify the failed step.

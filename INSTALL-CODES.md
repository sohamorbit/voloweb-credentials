# Installing VoloWeb Credentials Community

Use the standalone installer for a **new, empty site**. A source archive contains the development files. To create an installer from source, follow the [build guide](CONTRIBUTING.md#build-the-installer).

## Prepare the account

1. Choose a domain or subdomain with HTTPS and an empty document root. A subdirectory such as `/credentials/` also works with Apache rewrites. In cPanel, **Domains** shows the document root for each domain.
2. Select PHP 8.3 or newer for the site and CLI. Enable cURL, DOM, Fileinfo, GD with FreeType, mbstring, OpenSSL, PDO MySQL, XML and Zip. Allow at least 128 MB of PHP memory. Larger PDFs may need more.
3. Create a dedicated empty MySQL or MariaDB database and a separate user. Assign that user privileges on this database only. Save the full database and user names, including any account prefixes.
4. Identify a writable directory in the account home outside **every** public document root. Allow space for the application, uploads and backups. Use a new private folder for each installation.
5. Extract `Credentials-Community-v0.4.2-Installer.zip` in the chosen empty web directory. Confirm that `install.php`, `index.php` and `.htaccess` are together. Remove the uploaded ZIP.

## Approve the site

Open the HTTPS installer and choose **Download approval file**. Use your hosting file manager or SFTP to upload `voloweb-approve.txt` beside `install.php`. Return to the original browser and select **Continue to database**. Only use a file you downloaded from your own installation page. The file is tied to this browser and site for up to 24 hours.

[Illustrated approval guide](docs/approval.md) · [Cloud activation](docs/cloud.md) · [VPS setup](docs/vps.md)

## Complete setup

1. Check the suggested private path and enter the database connection details. Keep the private directory outside all websites on the account.
2. Enter your organization, HTTPS website and support email. Create the first administrator with an individual mailbox and a password different from the database password.
3. Save the private folder path and the displayed worker command. Add that command to **cPanel → Cron Jobs** once per minute. Confirm its PHP executable is version 8.3 or newer. Use only one job for this installation.
4. Open `/login`. A return visit to `install.php` should report that installation is locked. Confirm the approval file and payload have been removed.

## Troubleshooting

| Symptom | What to check |
| --- | --- |
| Approval failed | Use the original browser and keep the filename unchanged. Check PHP extensions, HTTPS and folder ownership. Reload the page and refresh File Manager. |
| URL routing check fails | Confirm the hidden `.htaccess` file was extracted and that the web server supports the rewrite rules. |
| Database contains tables | Choose the dedicated empty database. Never clear tables in another application. |
| Setup stopped during initialization | Keep the original private directory and database. Check the log reference, storage quota and privileges before resuming. If the installer is locked, try signing in with the administrator you created. |
| Scheduled messages are waiting | Confirm the cron path, CLI extensions and PHP version. Run the displayed command in the private application folder and check the private application logs. |

Back up the private directory including `.env`, the web directory and the database as one set. Keep backups outside public directories. Never post approval files or activation codes, passwords, signatures, email logs or real HR records in support requests.

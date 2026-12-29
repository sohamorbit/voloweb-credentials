[← Handbook](README.md)

# Install on a VPS

Install VoloWeb Credentials on a dedicated VPS using Apache, HTTPS, PHP 8.3 or newer and MySQL or MariaDB. This walkthrough uses Ubuntu 24.04 with Apache and PHP 8.3. If your VPS already has a hosting panel, use its site tools and the [cPanel instructions](install.md) instead.

## 1. Prepare a separate site

Point a new hostname at the VPS and configure a valid HTTPS certificate for it. Use a dedicated site account and PHP-FPM pool. Keep your private application folder outside all document roots. Replace `verify.example.test` and the example account `credentials` throughout this guide.

On a fresh Ubuntu 24.04 server, these packages supply the web runtime. On a shared server, have the server administrator provision an isolated site using the existing stack.

```sh
sudo apt update
sudo apt install apache2 php8.3-fpm php8.3-cli php8.3-curl php8.3-gd php8.3-mbstring php8.3-mysql php8.3-xml php8.3-zip unzip
sudo a2enmod rewrite proxy_fcgi setenvif ssl
php8.3 -v
php8.3 -m
```

Use an existing database server or install MySQL separately. Create a dedicated empty database and user with privileges on that database only. Use a strong database password and keep it out of the command history.

## 2. Configure the web directory

Assume your site account has a writable `/srv/credentials` and an empty `/srv/credentials/public_html`. The FPM pool should run as the dedicated user and listen on the socket below. The Apache user needs permission to reach this socket and serve the web folder. Set the PHP memory limit to at least 128 MB. Keep the private application directory owner-only.

Add these directives inside the site's HTTPS virtual host. Configure the certificate paths for your domain using your certificate provider’s instructions.

```apache
ServerName verify.example.test
DocumentRoot /srv/credentials/public_html
<Directory /srv/credentials/public_html>
    Options -Indexes +FollowSymLinks
    AllowOverride All
    Require all granted
</Directory>
<FilesMatch "\.php$">
    SetHandler "proxy:unix:/run/php/credentials.sock|fcgi://localhost/"
</FilesMatch>
```

Test the FPM and Apache configuration before reloading them. Use the socket from your actual pool. Confirm that HTTPS serves PHP for this hostname before uploading the installer. The [Ubuntu PHP guide](https://documentation.ubuntu.com/server/how-to/web-services/install-php/) and [Apache override reference](https://httpd.apache.org/docs/2.4/mod/core.html#allowoverride) explain the server settings.

```sh
sudo php-fpm8.3 -t
sudo apache2ctl configtest
sudo systemctl reload php8.3-fpm
sudo systemctl reload apache2
```

## 3. Install as the site user

Upload the installer ZIP outside the web root. As the site user, extract it into the new empty site folder. Keep the hidden `.htaccess` file.

```sh
cd /srv/credentials
unzip -n Credentials-Community-v0.4.2-Installer.zip -d public_html
```

Open `https://verify.example.test/install.php` on your own domain. Confirm all checks pass, download the approval file, then upload it beside `install.php` using SFTP. Continue from the original browser.

![The same hosting checks and ownership step appear on a VPS. The PHP version reflects the server.](assets/screens/check.png)

Enter the database details. Expand **Private application folder** and use `/srv/credentials/portal` or another new directory outside every website. The parent must be writable by the dedicated site user.

![The database form includes a collapsible private directory setting.](assets/screens/database.png)

Enter your administrator details and choose **Install Credentials**. Keep the private path and worker command shown on the finish screen.

![The administrator details are entered once and can be changed later in the workspace.](assets/screens/administrator.png)

## 4. Schedule the worker

Use the site user's crontab. Run the command manually once in the private folder before scheduling. Adjust the executable and folder to match your server. The five stars belong in a user crontab.

```cron
* * * * * cd /srv/credentials/portal && /usr/bin/php8.3 artisan credentials:work --no-interaction >> /dev/null 2>&1
```

Open `/login`, confirm the installer reports a locked installation, and follow [Backups and updates](maintenance.md). Keep the system patched, restrict database connectivity and use one worker entry per portal.

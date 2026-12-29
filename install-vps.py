#!/usr/bin/env python3
"""Interactive first install of VoloWeb Credentials Community on a fresh Ubuntu VPS."""

import getpass
import hashlib
import ipaddress
import json
import os
from pathlib import Path
import re
import secrets
import shutil
import socket
import subprocess
import sys
import time
from urllib.parse import urlencode

VERSION = "0.4.3"
ARCHIVE = f"Credentials-Community-v{VERSION}-Installer.zip"
DOWNLOAD = f"https://github.com/sohamorbit/voloweb-credentials/releases/download/v{VERSION}/{ARCHIVE}"
DIGEST = "2dd4c62218304ccb8e48ad8838ad42040b5ebfa76265c642b09e2bcde820f3c8"
STATE = Path("/var/lib/voloweb-credentials-setup")
SITE = Path("/srv/voloweb-credentials")
WEB = SITE / "public_html"
PRIVATE = SITE / "private"
APP = PRIVATE / "app"
ACME = SITE / "acme"
SITE_USER = "vwportal"
DB = "vwcredentials"
APACHE = Path("/etc/apache2/sites-available")
HTTP = APACHE / "voloweb-http.conf"
HTTPS = APACHE / "voloweb-https.conf"
POOL = Path("/etc/php/8.3/fpm/pool.d/voloweb.conf")
CRON = Path("/etc/cron.d/voloweb-credentials")
CURL = ["curl", "-q", "--silent", "--show-error", "--proto", "=https", "--connect-timeout", "12"]


def require(ok, message):
    if not ok:
        raise SystemExit(message)


def run(*args, data=None, capture=False, tty=None):
    options = {"stdout": subprocess.PIPE} if capture else {}
    if tty is not None:
        options["stdin"] = tty
    elif data is None:
        options["stdin"] = subprocess.DEVNULL
    return subprocess.run(args, check=True, input=data, **options).stdout


def create(path, text, mode=0o600):
    """Never replace a pre-existing configuration or follow a symlink."""
    with path.open("x", encoding="utf-8") as stream:
        stream.write(text)
        os.fchmod(stream.fileno(), mode)


def config(path, text):
    if path.exists():
        require(not path.is_symlink() and path.read_text() == text, f"Existing configuration at {path}. Stopped.")
    else:
        create(path, text, 0o644)


def hostname(value):
    name = value.lower().strip().rstrip(".")
    labels = name.split(".")
    require(len(name) <= 172 and len(labels) > 1 and re.fullmatch("[a-z]{2,63}", labels[-1])
            and all(re.fullmatch("[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?", label) for label in labels),
            "Enter a DNS hostname such as verify.example.org, without https:// or a path.")
    return name


def ask(prompt):
    answer = input(prompt + ": ").strip()
    require(answer and answer.isprintable(), "A value is required.")
    return answer


def details(domain):
    org = ask("Organization name")
    support = ask("Public support email")
    name = ask("First administrator's name")
    email = ask("Private administrator email")
    require(len(org) <= 100 and len(name) <= 120, "Shorten the organization or administrator name.")
    for address in (support, email):
        require(len(address) <= 180 and re.fullmatch(r"[^@\s]+@[^@\s]+\.[^@\s]+", address),
                "Enter valid email addresses.")
    password = getpass.getpass("Choose an administrator password (12+ characters): ")
    require(12 <= len(password) and len(password.encode()) <= 72 and password.strip() == password
            and password.isprintable(), "Use 12 or more characters, up to 72 bytes, without outer spaces.")
    require(password == getpass.getpass("Confirm password: "), "Passwords do not match.")
    return dict(organization=org, website="https://" + domain, support=support, name=name,
                email=email, password=password, confirm=password)


def preflight():
    import platform
    import pwd

    version = platform.freedesktop_os_release()
    require(version.get("ID") == "ubuntu" and version.get("VERSION_ID") == "24.04",
            "Use a fresh Ubuntu 24.04 LTS VPS. For other systems, see docs/vps.md.")
    require(os.geteuid() == 0 and Path("/run/systemd/system").is_dir(),
            "Run as root on a VPS using systemd.")
    require(shutil.which("curl") and shutil.which("ss"), "Install curl and iproute2 first.")
    require(not any(Path(p).exists() for p in (
        "/usr/local/cpanel", "/usr/local/psa", "/etc/psa", "/usr/local/directadmin",
        "/usr/local/lsws", "/www/server/panel", "/usr/local/hestia", "/etc/nginx",
        "/etc/caddy", "/var/lib/docker", "/etc/webmin", "/usr/local/CyberCP")),
        "Hosting panel, container host or existing web stack detected. Use a fresh VPS.")
    require(not (WEB / "portal-location.php").exists() and not (STATE / "installed").exists(),
            "A portal already exists. Use /login. This command does not update or reset installations.")
    prior = None
    if STATE.exists():
        require(not STATE.is_symlink() and STATE.stat().st_uid == 0 and STATE.stat().st_mode & 0o077 == 0
                and (STATE / "domain").is_file(), "Unrecognized setup state. Review it before retrying.")
        enabled = Path("/etc/apache2/sites-enabled")
        require(all(x.name in {"000-default.conf", HTTP.name, HTTPS.name} for x in enabled.glob("*")),
                "Other Apache sites detected. Stopped.")
        prior = hostname((STATE / "domain").read_text())
        if (STATE / "packages-started").is_file():
            require((STATE / "packages-started").read_text() == VERSION,
                    "Use the same installer version to finish this setup.")
            return prior
    occupied = [SITE, POOL, CRON, Path("/var/lib/mysql"), Path("/etc/apache2"),
                Path("/etc/php"), Path("/etc/letsencrypt"), Path("/var/www"), Path("/etc/mysql")]
    require(not any(p.exists() or p.is_symlink() for p in occupied),
            "Existing web, PHP, TLS or database files found. Use a fresh VPS.")
    require(not run("ss", "-Hlntu", "sport = :80 or sport = :443 or sport = :3306", capture=True).strip(),
            "Port 80, 443 or 3306 is already in use. Stopped.")
    try:
        pwd.getpwnam(SITE_USER)
    except KeyError:
        pass
    else:
        raise SystemExit("The site user already exists. Stopped.")
    require(shutil.disk_usage("/").free >= 2 * 1024**3, "Allow at least 2 GiB of free disk space.")
    return prior


def download():
    archive = STATE / ARCHIVE
    if not archive.exists():
        print("Downloading Community", VERSION, flush=True)
        run(*CURL, "--fail", "--location", "--proto-redir", "=https", "--max-time", "300",
            "--retry", "2", DOWNLOAD, "--output", STATE / "download.part")
        require(hashlib.sha256((STATE / "download.part").read_bytes()).hexdigest() == DIGEST,
                "Release checksum mismatch. The archive was not extracted.")
        (STATE / "download.part").rename(archive)
    require(hashlib.sha256(archive.read_bytes()).hexdigest() == DIGEST, "Archive integrity check failed.")
    return archive


def packages():
    if (STATE / "packages").exists():
        return
    run("apt-get", "update")
    if not (STATE / "packages-started").exists():
        create(STATE / "packages-started", VERSION)
    os.environ["DEBIAN_FRONTEND"] = "noninteractive"
    run("apt-get", "-y", "--no-remove", "install", "apache2", "mariadb-server", "certbot",
        "cron", "ca-certificates", "unzip", "php8.3-fpm", "php8.3-cli", "php8.3-curl", "php8.3-gd",
        "php8.3-mbstring", "php8.3-mysql", "php8.3-xml", "php8.3-zip")
    os.environ.pop("DEBIAN_FRONTEND", None)
    run("systemctl", "enable", "--now", "apache2", "mariadb", "php8.3-fpm", "cron", "certbot.timer")
    run("a2enmod", "rewrite", "proxy_fcgi", "setenvif", "ssl")
    create(STATE / "packages", VERSION)


def http_config(domain):
    return f"""<VirtualHost *:80>
    ServerName {domain}
    DocumentRoot {ACME}
    <Directory "{ACME}">
        Options None
        AllowOverride None
        Require all granted
    </Directory>
    RewriteEngine On
    RewriteCond %{{REQUEST_URI}} !^/[.]well-known/acme-challenge/
    RewriteRule ^ https://{domain}%{{REQUEST_URI}} [R=301,L]
</VirtualHost>
"""


def https_config(domain):
    return f"""<VirtualHost *:443>
    ServerName {domain}
    DocumentRoot {WEB}
    SSLEngine on
    SSLCertificateFile /etc/letsencrypt/live/{domain}/fullchain.pem
    SSLCertificateKeyFile /etc/letsencrypt/live/{domain}/privkey.pem
    RewriteEngine On
    RewriteCond %{{HTTP_HOST}} !^{re.escape(domain)}(:443)?$ [NC]
    RewriteRule ^ - [F,L]
    <Directory "{WEB}">
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
        <FilesMatch "[.]php$">
            SetHandler "proxy:unix:/run/php/voloweb.sock|fcgi://localhost/"
        </FilesMatch>
        <Files "install.php">
            Require ip 127.0.0.1 ::1
        </Files>
    </Directory>
    ProxyTimeout 180
</VirtualHost>
"""


def certificate(domain):
    SITE.mkdir(mode=0o755, exist_ok=True)
    ACME.mkdir(mode=0o755, exist_ok=True)
    for directory in (SITE, ACME):
        require(not directory.is_symlink() and directory.stat().st_uid == 0, "Unexpected site directory.")
        directory.chmod(0o755)
    config(HTTP, http_config(domain))
    run("a2ensite", HTTP.name)
    run("apache2ctl", "configtest")
    run("systemctl", "restart", "apache2")
    print("Certbot will request HTTPS for", domain, "and ask you to review the CA terms.", flush=True)
    run("certbot", "certonly", "--webroot", "-w", ACME, "-d", domain, "--cert-name", domain,
        "--keep-until-expiring", "--deploy-hook", "/usr/bin/systemctl reload apache2", tty=sys.stdin)


def prepare_site(domain, archive):
    if not (STATE / "account").exists():
        run("useradd", "--system", "--user-group", "--no-create-home", "--home-dir", SITE,
            "--shell", "/usr/sbin/nologin", SITE_USER)
        create(STATE / "account", SITE_USER)
    if not (STATE / "files").exists():
        for directory, mode in ((PRIVATE, "0700"), (WEB, "0755")):
            require(not directory.is_symlink() and (not directory.exists() or not any(directory.iterdir())),
                    f"{directory} contains files. Stopped.")
            run("install", "-d", "-o", SITE_USER, "-g", SITE_USER, "-m", mode, directory)
        # Extract as the site account. The verified ZIP never enters the web root.
        with archive.open("rb") as package:
            run("runuser", "-u", SITE_USER, "--", "sh", "-c", 'umask 077; cat > "$1"', "sh",
                PRIVATE / "installer.zip", tty=package)
        run("runuser", "-u", SITE_USER, "--", "sh", "-c",
            'umask 022; unzip -qn "$1" -d "$2" && chmod -R u=rwX,go=rX "$2" && rm "$1"',
            "sh", PRIVATE / "installer.zip", WEB)
        create(STATE / "files", VERSION)
    config(POOL, f"""[voloweb]
user = {SITE_USER}
group = {SITE_USER}
listen = /run/php/voloweb.sock
listen.owner = www-data
listen.group = www-data
listen.mode = 0660
pm = ondemand
pm.max_children = 4
pm.process_idle_timeout = 15s
php_admin_value[memory_limit] = 256M
php_admin_value[max_execution_time] = 150
php_admin_flag[display_errors] = off
""")
    config(HTTPS, https_config(domain))
    run("php-fpm8.3", "-t")
    run("a2ensite", HTTPS.name)
    run("apache2ctl", "configtest")
    run("systemctl", "restart", "php8.3-fpm")
    run("systemctl", "reload", "apache2")


def database():
    password_file = STATE / "database-password"
    if not password_file.exists():
        create(password_file, secrets.token_hex(32))
    password = password_file.read_text()
    require(re.fullmatch("[0-9a-f]{64}", password), "Invalid database configuration.")
    if not (STATE / "database").exists():
        sql = f"""CREATE DATABASE {DB} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER '{SITE_USER}'@'localhost' IDENTIFIED BY '{password}';
GRANT ALL PRIVILEGES ON {DB}.* TO '{SITE_USER}'@'localhost';
"""
        # Never pass even a temporary password in the process list or diagnostics.
        result = subprocess.run(["mariadb", "--protocol=socket", "--user=root"],
                                input=sql.encode(), capture_output=True)
        require(result.returncode == 0, "Database preparation stopped. Check MariaDB and existing users or databases.")
        create(STATE / "database", DB)
    return password


def run_wizard(domain, owner, password):
    url = "https://" + domain
    cookies = STATE / "wizard.cookies"

    def request(path, fields=None, status=200):
        args = [*CURL, "--max-time", "180", "--noproxy", "*", "--resolve", domain + ":443:127.0.0.1",
                "-b", cookies, "-c", cookies, "-w", "\n%{http_code}", url + path]
        data = None
        if fields is not None:
            args.extend(["-H", "Origin: " + url, "-H", "X-VW-Setup: 1", "--data-binary", "@-"])
            data = urlencode(fields).encode()
        body, _, code = run(*args, data=data, capture=True).rpartition(b"\n")
        if fields is not None and code == b"422":
            raise SystemExit("Installer stopped. " + json.loads(body)["error"])
        require(code == str(status).encode(), f"Unexpected HTTP response at {path.split('?')[0]}. Check Apache and PHP-FPM.")
        return body

    # A graceful reload can briefly serve the old site. Retry only this read-only probe.
    for attempt in range(8):
        try:
            require(request("/vw-setup-probe").strip() == b"vw-route-ready", "Check Apache rewrites.")
            break
        except (SystemExit, subprocess.CalledProcessError):
            if attempt == 7:
                raise
            time.sleep(1)
    require(b"Download approval file" in request("/install.php"), "Installer checks failed. Check PHP and disk space.")
    proof = request("/install.php?approve=1")
    require(proof.startswith(b"VoloWeb Credentials site approval\n") and len(proof) < 512, "Invalid ownership file.")
    run("runuser", "-u", SITE_USER, "--", "sh", "-c",
        'umask 077; cd "$1" && cat > .approval-tmp && mv -fT .approval-tmp voloweb-approve.txt',
        "sh", WEB, data=proof)
    request("/voloweb-approve.txt", status=403)
    fields = dict(owner, database=DB, username=SITE_USER, host="localhost", port="3306",
                  dbpass=password, private=str(APP))
    for phase in ("unlock", "database", "prepare", "finish"):
        print("Installer step:", phase, flush=True)
        result = json.loads(request("/install.php", dict(fields, step=phase)))
        require(result.get("ok") is True, "Installation did not complete.")
    request("/install.php", status=410)
    require(b"password" in request("/login"), "The administrator sign-in page could not be verified.")


def worker():
    config(CRON, f"""* * * * * {SITE_USER} cd {APP} && /usr/bin/php8.3 artisan credentials:work --no-interaction > /dev/null 2>&1
""")
    run("runuser", "-u", SITE_USER, "--", "/usr/bin/php8.3", APP / "artisan",
        "credentials:work", "--no-interaction")


def main():
    import fcntl

    os.umask(0o022)
    os.environ["PATH"] = "/usr/sbin:/usr/bin:/sbin:/bin"
    os.chdir("/")
    prior = preflight()
    require(sys.stdout.isatty(), "Open an interactive SSH terminal to run setup.")
    sys.stdin = open("/dev/tty", encoding="utf-8")
    # The parent shell may be piping the installer. Ask for secrets on the terminal only.
    print("VoloWeb Credentials Community", VERSION, "· fresh Ubuntu 24.04 VPS")
    domain = prior or hostname(ask("Portal domain, for example verify.example.org"))
    addresses = {item[4][0] for item in socket.getaddrinfo(domain, 443, type=socket.SOCK_STREAM)}
    require(addresses and all(ipaddress.ip_address(ip).is_global for ip in addresses),
            "Point the domain to a public VPS address before setup.")
    print(f"Portal: https://{domain}  DNS: {', '.join(sorted(addresses))}")
    print("This installs Apache, PHP 8.3, MariaDB, cron, Certbot and a dedicated portal.")
    print("Verify that every DNS address points here and ports 80 and 443 are reachable.")
    require(ask("Type the portal hostname to confirm installation") == domain, "Cancelled.")
    owner = details(domain)
    if not prior:
        STATE.mkdir(mode=0o700)
        create(STATE / "domain", domain)
    with (STATE / "setup.lock").open("a") as lock:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        require(not (WEB / "portal-location.php").exists(), "Already installed. Use /login.")
        archive = download()
        packages()
        certificate(domain)
        prepare_site(domain, archive)
        run_wizard(domain, owner, database())
        for item in ("wizard.cookies", "database-password", ARCHIVE):
            (STATE / item).unlink(missing_ok=True)
        worker()
        create(STATE / "installed", VERSION)
    print(f"\nSetup complete. Sign in at https://{domain}/login")
    print("Enable two-factor authentication and configure SMTP. Your worker is already scheduled.")


if __name__ == "__main__":
    try:
        main()
    except (KeyboardInterrupt, EOFError):
        sys.exit("Setup interrupted. Existing data was kept.")
    except subprocess.CalledProcessError as error:
        sys.exit(f"{error.cmd[0]} failed (exit {error.returncode}). Review the output before retrying.")
    except (OSError, ValueError) as error:
        sys.exit(f"Setup stopped: {error}")

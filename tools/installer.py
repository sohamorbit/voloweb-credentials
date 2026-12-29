"""Build a fresh-install artifact from a clean community checkout, never an installed tenant."""

import argparse
import hashlib
import json
import os
import shutil
import subprocess
import tempfile
import zipfile
from pathlib import Path

root = Path(__file__).resolve().parents[1]
os.chdir(root)
parser = argparse.ArgumentParser()
parser.add_argument(
    "--out", type=Path, default=Path("dist/Credentials-Community-v0.4.3-Installer.zip")
)
parser.add_argument(
    "--vendor", type=Path, help="Optional offline clean production-only dependency tree"
)
args = parser.parse_args()
composer = (
    ["php", os.environ["COMPOSER_PHAR"]]
    if os.environ.get("COMPOSER_PHAR")
    else ["composer"]
)


def dependencies(dst, vendor=None):
    if vendor:
        if any(f.is_symlink() for f in vendor.rglob("*")):
            raise SystemExit("Vendor must not contain symlinks")
        shutil.copytree(vendor, dst / "vendor")
        action = ["dump-autoload"]
    else:
        action = ["install", "--prefer-dist"]
    subprocess.run(
        composer
        + action
        + ["--no-dev", "--no-plugins", "--no-scripts", "--no-interaction", "-o", "-q"],
        cwd=dst,
        check=True,
    )

    def inventory(rows):
        return {
            p["name"]: (p["version"], p.get("dist", {}).get("reference")) for p in rows
        }

    expected = inventory(json.loads((dst / "composer.lock").read_text())["packages"])
    installed = inventory(
        json.loads((dst / "vendor/composer/installed.json").read_text())["packages"]
    )
    if expected != installed:
        raise SystemExit("Production dependencies must exactly match lock file")


def copy(p, dst):
    if (
        p.is_symlink()
        or p.name
        in [
            ".env",
            "auth.json",
            "portal-location.php",
            "setup-key.php",
            "voloweb-approve.txt",
            "setup-package.php",
        ]
        or p.suffix
        in [".key", ".pem", ".log", ".sqlite", ".sql", ".eml", ".pdf", ".zip"]
    ):
        raise SystemExit(f"Unexpected file {p}")
    if not p.is_file():
        return
    dst.parent.mkdir(parents=True, exist_ok=True)
    shutil.copyfile(p, dst)


def archive(folder, output):
    with zipfile.ZipFile(output, "w", zipfile.ZIP_DEFLATED, compresslevel=5) as z:
        for p in sorted(folder.rglob("*")):
            if p.is_symlink():
                raise SystemExit(f"Unexpected link {p}")
            z.write(p, p.relative_to(folder))


if not Path("public/build/manifest.json").is_file():
    raise SystemExit("Run npm ci and npm run build first.")
with tempfile.TemporaryDirectory() as tmp:
    payload = Path(tmp) / "application"
    outer = Path(tmp) / "web"
    for name in [
        "LICENSE",
        "THIRD-PARTY.md",
        "package.json",
        "package-lock.json",
        "artisan",
        ".env.example",
        "composer.json",
        "composer.lock",
        "resources/offer-stamp/composer.json",
        "resources/offer-stamp/composer.lock",
        "bootstrap/app.php",
        "bootstrap/providers.php",
        "public/.htaccess",
        "public/index.php",
        "public/brand.woff2",
        "public/credentials.png",
        "public/mark.png",
    ]:
        copy(Path(name), payload / name)
    for name in [
        "app",
        "config",
        "database/migrations",
        "database/seeders",
        "database/factories",
        "routes",
        "resources/views",
        "resources/js",
        "resources/css",
        "resources/certificates",
        "licenses",
        "public/build",
    ]:
        for f in Path(name).rglob("*"):
            copy(f, payload / f)
    for sub in [
        "bootstrap/cache",
        "storage/app/private",
        "storage/app/public",
        "storage/logs",
        "storage/framework/cache/data",
        "storage/framework/sessions",
        "storage/framework/views",
    ]:
        (payload / sub).mkdir(parents=True, exist_ok=True)
    dependencies(payload, args.vendor)
    dependencies(
        payload / "resources/offer-stamp",
        Path("resources/offer-stamp/vendor") if args.vendor else None,
    )
    private = Path(tmp) / "private.zip"
    archive(payload, private)
    for f in (payload / "public").rglob("*"):
        if f.name not in ("index.php", ".htaccess"):
            copy(f, outer / f.relative_to(payload / "public"))
    for name in [
        ".htaccess",
        "index.php",
        "install.php",
        "setup.css",
        "voloweb.webp",
        "setup.js",
        "setup-engine.php",
        "setup-page.php",
    ]:
        copy(Path("installer") / name, outer / name)
    data = private.read_bytes()
    (outer / "setup-package.php").write_bytes(
        b"<?php http_response_code(404); exit; __halt_compiler();\n" + data
    )
    engine = outer / "setup-engine.php"
    if engine.read_text().count("WIZARD_PAYLOAD_SHA256") != 1:
        raise SystemExit("Missing digest slot")
    engine.write_text(
        engine.read_text().replace(
            "WIZARD_PAYLOAD_SHA256", hashlib.sha256(data).hexdigest()
        )
    )
    args.out.parent.mkdir(parents=True, exist_ok=True)
    archive(outer, args.out)
    print(args.out.name, args.out.stat().st_size, "bytes")

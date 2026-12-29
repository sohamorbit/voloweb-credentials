# Developer guide

Use PHP 8.3+, Composer 2, Node.js 22.12+ with npm, and Python 3.10+ for packaging. Install the PHP extensions in the [hosting guide](INSTALL-CODES.md#prepare-the-account) and PDO SQLite for isolated tests.

## Prepare a local checkout

Run from the project root in a disposable development environment. Keep production settings and personal records out of this checkout.

```sh
mkdir -p bootstrap/cache storage/app/private storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs
composer install
composer install --working-dir=resources/offer-stamp --no-dev
npm ci
npm run build
```

## Run the checks

The test suite uses an in-memory SQLite database. Start with a clean configuration cache and no production environment variables.

```sh
php vendor/bin/pint --test --no-cache
composer audit --locked
composer audit --working-dir=resources/offer-stamp --locked
npm audit --package-lock-only --ignore-scripts
python3 -I -B tests/test_vps_installer.py
APP_ENV=testing APP_KEY="$(php -r 'echo "base64:".base64_encode(random_bytes(32));')" DB_CONNECTION=sqlite DB_DATABASE=:memory: php vendor/bin/phpunit
```

The VPS safety checks require Python 3.11+ and run without root, network access or system services.

Run `php vendor/bin/pint` to apply the PSR-12 configuration. Rebuild browser assets after changing a template, stylesheet or script.

## Build the installer

```sh
python3 tools/installer.py
```

The resulting `dist/Credentials-Community-v0.4.3-Installer.zip` includes locked runtime dependencies and compiled assets. Set `COMPOSER_PHAR` to an absolute path when Composer is available only as a PHAR. Test a new installation over HTTPS with a dedicated database before distributing an archive.

## Maintain the handbook

Edit the Markdown files in `tools/guides/`. Keep navigation and the rendering code in `tools/build-docs.cjs` and `tools/guide-layout.cjs`. The generator uses the project's Composer and npm dependencies. Rebuild after editing a page.

```sh
node tools/build-docs.cjs
```

Store screenshots from a clean, fictional organization in `docs/assets/screens/`. Use the PNG filename as the Markdown image target and an explanatory caption as the alt text. Never capture keys, invite URLs, signatures or real employee records. Open `docs/index.html` locally to check the results. Include the rebuilt HTML pages, GitHub Markdown guides and search index with each change. For the [VoloWeb documentation website](https://voloweb.io/docs/), start with an empty `dist/docs/` and run `node tools/build-docs.cjs --website`. Deploy the resulting `docs/` directory under the web root. This build uses directory URLs, includes `docs/sitemap.xml` and leaves the main website sitemap alone.

## Project layout

| Area | Files |
| --- | --- |
| Public and administrative routes | `routes/web.php` |
| Credential workflows and PDF rendering | `app/Support/` |
| HR and private signing | `app/Offers/` and `resources/views/hr/` |
| Email, sender configuration and templates | `app/Communication/` |
| Form validation and request handlers | `app/Http/Requests/` and `app/Http/Controllers/` |
| Layouts and browser assets | `resources/views/`, `resources/css/` and `resources/js/` |
| Database setup and migrations | `database/` |
| Browser installer | `installer/` and `tools/installer.py` |

For changes to public verification, test both valid and revoked credentials. For HR changes, check authorization, private document downloads and consent history using synthetic records. Include regression tests for behavior changes. Describe any required data migration or rollback steps with the change.

[← Handbook](README.md) · [Read on VoloWeb](https://voloweb.io/docs/development/)

# Build from source

Use the Community source archive for development. For a normal hosting account, follow [Install on cPanel](install.md) with the prebuilt installer instead.

## Prepare a local checkout

Use PHP 8.3+, Composer 2, Node.js 22.12+ with npm and Python 3.10+ for packaging. Install the [hosting extensions](install.md#check-your-hosting) and PDO SQLite for tests. Run these commands from the extracted source root on a development machine.

```sh
mkdir -p bootstrap/cache storage/app/private storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs
composer install
composer install --working-dir=resources/offer-stamp --no-dev
npm ci
npm run build
```

## Run isolated tests

Use a disposable checkout with no production database, cached configuration or real mail settings. The temporary key below is for in-memory tests only.

```sh
php vendor/bin/pint --test --no-cache
APP_ENV=testing APP_KEY="$(php -r 'echo "base64:".base64_encode(random_bytes(32));')" DB_CONNECTION=sqlite DB_DATABASE=:memory: php vendor/bin/phpunit
```

## Build a fresh installer

```sh
python3 tools/installer.py
```

Check `dist/Credentials-Community-v0.4.3-Installer.zip`. If necessary, set `COMPOSER_PHAR` to an absolute path. Test on an empty HTTPS site with its own database before distribution.

## Update the documentation

Edit the Markdown in `tools/guides/`. Place clean, example-only screenshots in `docs/assets/screens/`. The generator reads the guide list and creates static HTML and a local search index.

```sh
node tools/build-docs.cjs
```

Open `docs/index.html` directly or serve the complete `docs/` folder as static files. Keep the site’s relative paths intact. The generated pages require no PHP, database, analytics or external scripts.

## License and credits

The Community application is available under the MIT license. See `LICENSE` and `THIRD-PARTY.md` in the source distribution. This site uses Plus Jakarta Sans and Lucide. Their notices are bundled with the [font](assets/Plus-Jakarta-Sans-OFL.txt) and [icons](assets/lucide-LICENSE.txt). The VoloWeb name and owl artwork identify the project.

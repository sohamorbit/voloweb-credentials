[← Handbook](README.md)

# Backups and updates

Keep the database, private files, encryption key and matching application version together. A database export alone cannot restore private documents.

## Make a recoverable backup

1. Record the domain, PHP version, cron command, current release and private application path. Pause new changes and scheduled work during a coordinated backup.
2. Export the portal’s own database using the host’s backup tools. Include the full private application folder, hidden `.env` file, `storage/app/private` and any custom storage configured for this portal.
3. Save the matching public entry files, including `.htaccess`, `portal-location.php` and compiled assets. Keep a copy of the exact release and any local changes.
4. Store the backup encrypted outside the web root with access restricted to authorized operators. Verify that the archive opens. Re-enable the normal worker after the backup window.

> **Preserve the original APP_KEY.** Changing it can make existing encrypted files and settings unreadable. Keep it out of tickets, screenshots, public Git repositories and shared documentation.

## Test a restore

Restore to an isolated host with its own database. Block outgoing email and scheduled work before starting. Restore the matching private and public files. Verify that paths point to the test copy and database credentials cannot reach production.

With the original key and a compatible PHP executable, run the following from the restored private folder.

```sh
php artisan credentials:check
```

Check administrator login, a stored PDF, an authorized private download and a known certificate status. Treat restored personal data as private. Record the result and remove test access when finished.

## Plan an update

Review the release instructions and any required database migrations. The Community installer is designed for an empty site. Never extract it over a working portal.

Test the target release against the isolated restore. Confirm the specific upgrade procedure, dependency requirements and rollback plan before scheduling changes. Preserve the original key, configuration, uploads and database. If an upgrade fails, restore the matched backup set.

## Routine checks

- Verify HTTPS, storage quota, PHP versions, cron results and failed messages.
- Review account permissions, active signatories and approved sender addresses.
- Keep production debugging off. Avoid public links to private storage.
- Repeat a restore drill after changing storage, hosting or the backup process.

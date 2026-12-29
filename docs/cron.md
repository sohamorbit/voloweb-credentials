[← Handbook](README.md) · [Read on VoloWeb](https://voloweb.io/docs/cron/)

# Set up the cron job

Community uses a short command that runs once a minute. It processes approved batches and due email without a continuously running worker.

## Use the finish screen

Save the exact worker command from **Your portal is ready**. It contains your private application path and a PHP executable. Each portal needs its own path. The folder containing `artisan` is the private application folder.

If you have terminal access, run the following in that folder with your host’s PHP 8.3+ executable. These checks do not send mail.

```sh
php -v
php artisan credentials:check
```

## Add one cron job

1. Open **cPanel → Advanced → Cron Jobs** and select **Once Per Minute**. The five scheduling fields should each show `*`.
2. Paste the worker command from the finish screen into **Command**. A typical command looks like the example below. Replace both paths with the ones for your hosting account.
3. Choose **Add New Cron Job** and check the list for duplicates. If your host restricts one-minute jobs, ask the provider which interval it supports.

```sh
cd '/home/account/credentials-private' && /usr/local/bin/php artisan credentials:work --no-interaction
```

The installer may append `>> /dev/null 2>&1` to silence command output. Never put passwords in a cron entry. The [official cPanel guide](https://docs.cpanel.net/cpanel/advanced/cron-jobs/) explains the schedule fields.

## Confirm the worker runs

When Communication Center is enabled, check **Overview → Mail queue** after a few minutes. Review the last run and any queued messages. For an approved CSV batch, refresh **Bulk issuance** and check the row results.

> **The worker performs real actions.** Review queued batches and mail before you start or resume it. Use `credentials:check` for a read-only check.

If the queue stays idle, confirm the exact path to `artisan`, the CLI PHP version, extensions and write access. Review [worker troubleshooting](troubleshooting.md#the-queue-is-stuck).

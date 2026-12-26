# Deployment Guide (Initial)

This guide records verified requirements and rollout safeguards; it is not a complete production runbook yet.

## Runtime requirements

- PHP 8.4+ matching `composer.json` (`^8.4`); Laragon PHP 8.4.27 is present in the inspected workstation.
- Composer dependencies from `composer.lock` and Node dependencies from `package-lock.json`.
- SQLite may be used for development; confirm MySQL engine/version and extensions for deployment.
- Keep application key, database credentials, mail/provider secrets and device credentials in environment/secret management. Never include `.env` values in diagnostics or audit artifacts.

## Build and boot checks

1. Select PHP 8.4 for the web server, CLI, Composer and Vite/Wayfinder child processes.
2. Run Composer platform checks and install from the lockfile.
3. Install JS dependencies from the lockfile and run frontend build/type/lint checks.
4. Verify Laravel boot, route listing, health endpoint, queue/reverb configuration and storage permissions.
5. Confirm the configured database target and migration ledger without printing credentials.

## Database rollout

- Back up before applying schema changes; verify restore to a separate database.
- Inspect deployed migration ledger before release. Preserve existing migration filenames and history.
- Exercise both clean installation and upgrade from a copy of the deployed schema/data.
- Do not run destructive reset/refresh commands against an institution database.
- Keep uploaded student/admission documents on private storage and verify authorized download paths.

## Scheduler and queue

Add Laravel's scheduler cron entry on the application host (replace the project path and PHP executable for that host):

```cron
* * * * * cd /path/to/darearqam && php artisan schedule:run >> /dev/null 2>&1
```

Run a supervised queue worker continuously:

```sh
php artisan queue:work --tries=3
```

Create a source release archive with Git so paths marked `export-ignore` are omitted:

```sh
git archive --format=zip --output=release.zip HEAD
```

The archive rules omit `.env`, `storage/*.key`, and `tmp/`. Review the archive contents before deployment and provide secrets through the host's environment or secret manager.

The attendance reports for parents are checked every hour and go out from eight in the morning, on the clock of each madrasa, after a week or month has ended; only where the madrasa switched that on. The scheduled overdue-invoice marker, previous-month Hifz summary refresh, and retention pruning are queued and use overlap and single-server locks. Set `ATTENDANCE_ALERT_LOG_RETENTION_DAYS` to configure alert-log retention; it defaults to 180 days. Offline devices are pruned when their expiry time has passed. The queue connection and cache store must be shared by all application nodes for the locks and jobs to work reliably.

## Still to document before production approval

MySQL-specific migration results, queue worker and scheduler supervision, Reverb health, email/SMS/WhatsApp provider setup and delivery reporting, backup retention/restore drill, log/failed-job alerting, HTTPS/session settings, incident response, and verified RTL/mobile acceptance are not established by this source audit.

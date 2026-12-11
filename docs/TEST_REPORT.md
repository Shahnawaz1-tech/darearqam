# Test Report

**Baseline date:** 2026-12-11

## Environment

- PATH-selected PHP: 8.3.33 (unsupported by `composer.json`).
- Laragon PHP 8.4.27 is installed and used for supported-runtime checks.
- Composer 2.10.3; Node 24.21.0; npm 11.19.0.
- 54 migration files and existing Pest feature/unit tests were found.

## Results

| Check | Result | Notes |
|---|---|---|
| `php artisan route:list --except-vendor` using PATH PHP 8.3.33 | Failed | Framework parse error in `Illuminate/Http/Request.php:119`; runtime is below supported requirement. |
| Same route list using PHP 8.4.27 | Passed | 169 routes discovered. |
| `php artisan migrate:status` using PATH PHP 8.3.33 | Failed | Same PHP parse error. |
| `php artisan migrate:status` using PHP 8.4.27 | Failed | Local MySQL connection to `127.0.0.1:3306` was refused/timed out. The migration ledger and live schema remain unverified; no migration was run. |
| `php artisan test` using PATH PHP 8.3.33 | Failed | Same PHP parse error; suite did not execute. |
| `php artisan test` using PHP 8.4.27 | Blocked before test discovery | PHPUnit reports it cannot open `vendor/autoload.php`. Direct PHP checks show `file_exists` and `file_get_contents` succeed but `is_readable` returns false for workspace files, including a temporary probe. This is an execution environment/filesystem metadata issue; the suite did not run. |
| Focused dashboard branch regression test using PHP 8.4.27 | Blocked before test discovery | Same PHPUnit bootstrap issue; new regression case is present but has not executed. |
| `npm run build` using PATH PHP 8.3.33 | Failed | Wayfinder invokes `php artisan wayfinder:generate`; blocked by PHP 8.3 parse error. |
| `npm run build` using PHP 8.4.27 after dashboard changes | Incomplete | Wayfinder build command did not finish within 30 seconds and was stopped; no successful bundle was produced or reported. |
| `npm run check` | Failed | Existing repository formatting issues remain in 71 files (including `vite.config.ts`). The changed frontend files were formatted with the targeted checker; unrelated files were left untouched. |
| `npm run types:check` using PHP 8.4.27 PATH after dashboard changes | Passed | `tsc --noEmit` exited successfully. |
| PHP syntax checks for dashboard controller and branch regression test | Passed | PHP 8.4.27 `-l` reported no syntax errors. |
| Pint check for dashboard controller and branch regression test | Passed | Both modified PHP files pass Pint formatting. |
| `git diff --check` | Passed | No whitespace errors in tracked changes. |
| Targeted `vp check` for changed frontend files | Formatting passed; lint warnings remain | All 9 selected files are formatted. The check reports 13 warnings (unused legacy layout values and defensive defaults); no errors were reported. |
| Composer non-dev platform requirements under PHP 8.4.27 | Passed | Required production platform checks report success. |

## Coverage gaps

Existing tests include authentication, student CRUD/enrollment, admission settings, attendance, fees, Hifz, parent authorization, tenant security, offline sync, result lookup security and authorization. No connected public admission application or inquiry inbox workflow was found to test. No comprehensive React interaction, mobile viewport or Urdu RTL suite is configured.

Do not describe blocked or incomplete checks as passed. Rerun the suite/build after the PHP filesystem metadata issue is resolved and the local database is available.

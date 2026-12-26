# Dare Arqam

## Requirements

- PHP 8.4 or newer
- Composer 2
- Node.js 22 or newer
- npm 10 or newer
- SQLite (used by the default project setup)

## First setup on a new laptop

Run these commands from the project directory:

```powershell
composer install
Copy-Item .env.example .env
php artisan key:generate
New-Item -ItemType File database/database.sqlite -Force
php artisan migrate --force
php artisan db:seed
npm ci
npm run build
php artisan optimize:clear
php artisan serve --host=127.0.0.1 --port=8000
```

Open <http://127.0.0.1:8000/>.

Normal database seeding does not insert demo accounts or sample academic records. To
bootstrap the first administrator, set `BOOTSTRAP_ADMIN_EMAIL` and a unique
`BOOTSTRAP_ADMIN_PASSWORD` (at least 14 characters) in the environment before running
`php artisan db:seed`. The bootstrap seeder never changes an existing account.

To manage all madrasas at `/platform` (approve, suspend, plans), give an existing account that
right with `php artisan platform:owner owner@example.com`. Add `--remove` to take it away.
That owner can add billing and support staff at `/platform/staff`, after switching on two-factor
sign-in at `/settings/two-factor`. If someone loses both the phone and the recovery codes, run
`php artisan two-factor:off person@example.com` on the server.

On your own computer, `php artisan db:seed --class=DemoAccountsSeeder` adds a demo login for
each role: super admin, admin, teacher, student and parent. Running it again resets their
passwords. `php artisan db:seed --class=DemoSuperAdminSeeder` adds only the super admin, and
refuses to run unless `APP_ENV` is `local`. The logins are listed in those two files.

Set `MADRASA_PUBLIC_TENANT_ID` to the tenant whose content appears on the public
website. To give every madrasa an address of its own (`name.example.com`, or its own
domain), see `docs/DOMAINS.md`. Contact form submissions are stored in that tenant's **Contact inquiries**
admin inbox, available to tenant owners, admins, and branch admins.

Books are configured under **Academic Management → Subjects** using the syllabus unit
type and optional total units. To load optional Urdu syllabus examples into the demo
madrasa in a non-production environment, run `php artisan db:seed
--class=SyllabusDemoSeeder` after running `MadrasaDemoSeeder`. Syllabus coverage exports
as CSV (Excel-compatible); the admin view can also
be printed or saved as PDF from the browser.

Do not copy `public/hot` or `node_modules` between laptops. The built frontend lives in
`public/build`, which is generated with `npm run build`.

## Development

### Select the supported PHP version in Laragon

The CLI, Composer, Laravel and Vite's Wayfinder process must all resolve PHP 8.4 or
newer. In Laragon, select PHP 8.4 under **Menu → PHP → Version**, then open a new
PowerShell window and verify `php -v` and `composer --version` before running the
commands below. Keep `composer.json`'s PHP requirement unchanged; PHP 8.3 cannot
boot this Laravel dependency set.

For a development server, run two terminals:

```powershell
php artisan serve --host=127.0.0.1 --port=8000
npm run dev
```

### Email delivery

Set `MAIL_MAILER=smtp` and configure `MAIL_SCHEME`, `MAIL_HOST`, `MAIL_PORT`,
`MAIL_USERNAME`, `MAIL_PASSWORD`, and `MAIL_FROM_ADDRESS` in `.env` using your
provider's SMTP settings and a sender address authorized by that provider. The
Mailtrap sandbox is for testing and sends only to its test inbox, not to users'
normal inboxes. After changing mail settings, clear cached configuration with
`php artisan config:clear`.

User approval notifications use the database queue. Keep a worker running in a
second development terminal so queued notifications are delivered:

```powershell
php artisan queue:work --tries=3
```

In production, run the worker under a process manager such as Supervisor and
restart it after deployments or configuration changes. Check failed messages
with `php artisan queue:failed`; retry them with `php artisan queue:retry all`.

### Real-time notifications and parent attendance alerts

Configure Laravel Reverb before enabling WebSocket notifications. Set
`BROADCAST_CONNECTION=reverb`, the `REVERB_APP_*` values, the public
`VITE_REVERB_*` values and the external host/port/scheme in `.env`. Keep both
long-running processes alive under Supervisor or another process manager:

```powershell
php artisan reverb:start
php artisan queue:work --tries=5
```

Run `npm run build` again after changing any `VITE_REVERB_*` values. Reverb
uses the Pusher protocol; the same Echo client can also connect to Pusher by
setting the Pusher broadcasting connection and credentials.

For parent messaging, set WhatsApp Cloud API values (`WHATSAPP_PHONE_NUMBER_ID`,
`WHATSAPP_ACCESS_TOKEN`, `WHATSAPP_API_VERSION`, `WHATSAPP_ATTENDANCE_TEMPLATE`,
and `WHATSAPP_TEMPLATE_LANGUAGE`) and/or Twilio SMS values
(`TWILIO_ACCOUNT_SID`, `TWILIO_AUTH_TOKEN`, and `TWILIO_SMS_FROM`) in `.env`.
Create and get approval for a WhatsApp utility template whose body has seven
text parameters, in this order: guardian name, student name, alert type,
morning/evening session, attendance date, occurrence count, and look-back days.
Mark guardian consent on the student record. Delivery is queued; the worker
must be running.

Parents of students who are absent, late or on leave today are told in the app
from the start. **Attendance → More → Parent alerts** switches this off, adds
email, WhatsApp or SMS, and holds the rarer warnings. Attendance of teachers and
staff never sends a message.

The weekly and monthly attendance reports are under **Attendance → Parent
reports**: open, print, or send them to one parent or to all. Reports by WhatsApp
need a second approved template with two text parameters (madrasa name, message)
in `WHATSAPP_REPORT_TEMPLATE` and `WHATSAPP_REPORT_LANGUAGE`. The link in a report
works for 60 days without an account and uses `APP_URL`, so that must be the
public address. Sending reports by themselves is off until the madrasa switches
it on, and needs the scheduler (`php artisan schedule:work`, or cron).

### QR attendance and ID cards

Admins can issue and print student or staff cards from **Attendance → QR ID cards**.
Students can view/print their card in their profile; teachers and staff can use
**My staff ID** on their dashboard. At `/attendance/scan`, an authenticated staff
member can use a supported phone camera or a USB QR reader. Teachers are limited
to their assigned classes. A student signed into their own account can scan their
own card from their profile to check in.

The server assigns a scan to the tenant-local date and morning session before
12:00, evening from 12:00 onward. Repeat scans for the same person and session
are ignored. Admins can reissue a lost card; that disables the previous QR token.
QR token values are encrypted in storage, with hashes used for lookup. Apply the
attendance QR migration before opening these pages.

Before testing the production build locally, stop `npm run dev` and remove the generated
development marker:

```powershell
Remove-Item public/hot -ErrorAction SilentlyContinue
npm run build
php artisan serve --host=127.0.0.1 --port=8000
```

## Production deployment

The whole way, with the web server, the daily work, updates and the way back, is in
[docs/DEPLOYMENT_GUIDE.md](docs/DEPLOYMENT_GUIDE.md). `php artisan server:check` says what a server still needs. In short:

Set `.env` to production values and keep secrets outside Git:

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://your-domain.example
# Optional: madrasas at name.your-domain.example. See docs/DOMAINS.md.
PLATFORM_DOMAIN=
# Optional: a database for each madrasa. See docs/SEPARATE_DATABASES.md.
MADRASA_OWN_DATABASES=false
SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=database
```

Run:

```powershell
composer install --no-dev --optimize-autoloader
npm ci
npm run build
php artisan migrate --force
php artisan madrasa:migrate
php artisan optimize
```

Because `QUEUE_CONNECTION=database` is used, keep `php artisan queue:work
--tries=3` running under a process manager in production as well.

Configure the web server document root to `public/`, enable HTTPS, and schedule
`php artisan schedule:run` at one-minute intervals if scheduled tasks are used, and
`php artisan server:watch` every five minutes: it emails the platform's owners when
something on the server breaks.

Madrasas can pay their plan invoices online once you have entered your own
gateway keys. This needs HTTPS, the scheduler and the queue worker. See
[docs/ONLINE_PAYMENTS.md](docs/ONLINE_PAYMENTS.md).

The whole site is backed up every night, and `php artisan backup:bring-back` puts it back. See
[docs/BACKUPS.md](docs/BACKUPS.md).

A madrasa that was erased for good can be brought back from its last backup with
`php artisan madrasa:bring-back backups/madrasa-…`. See
[docs/ERASING_A_MADRASA.md](docs/ERASING_A_MADRASA.md).

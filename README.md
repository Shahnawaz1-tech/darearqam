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

Do not copy `public/hot` or `node_modules` between laptops. The built frontend lives in
`public/build`, which is generated with `npm run build`.

## Development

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

Before testing the production build locally, stop `npm run dev` and remove the generated
development marker:

```powershell
Remove-Item public/hot -ErrorAction SilentlyContinue
npm run build
php artisan serve --host=127.0.0.1 --port=8000
```

## Production deployment

Set `.env` to production values and keep secrets outside Git:

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://your-domain.example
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
php artisan optimize
```

Because `QUEUE_CONNECTION=database` is used, keep `php artisan queue:work
--tries=3` running under a process manager in production as well.

Configure the web server document root to `public/`, enable HTTPS, and schedule
`php artisan schedule:run` at one-minute intervals if scheduled tasks are used.

# Putting the software on a public server

What a server needs, in the order to do it, and how to check it. Written for Ubuntu 24.04 with nginx and MySQL; another
Linux works the same way with other package names.

**Not rehearsed yet.** No public server has been set up from this guide. Do it once on a test address, with invented
records, before a real madrasa uses it. What is still missing for real records is at the end.

The software checks its own server: `php artisan server:check`, or the page **Server** in the platform area
(`/platform/server`, only for the platform's owner). Go on until neither has a red point left.

## 1. What the server needs

- PHP 8.4 with FPM (Ubuntu 24.04 has 8.3; the package source `ppa:ondrej/php` has 8.4) with `curl`, `gd` (photos and
  bank QR pictures), `intl` (Hijri dates), `mbstring`, `mysql`, `opcache` (makes every page several times faster) and `xml`:
  `apt install php8.4-fpm php8.4-{curl,gd,intl,mbstring,mysql,opcache,xml}`
- MySQL 8.0, and its programs `mysqldump` and `mysql` for the backups. If MySQL runs on another computer:
  `apt install mysql-client`
- nginx, and a certificate for the address (Let's Encrypt is free)
- Composer, and Node 24 (or 22.18 and newer) for building the pages (they can also be built elsewhere and copied)
- 2 GB of memory or more, and room for the uploaded files

In `php.ini` of FPM: `upload_max_filesize = 64M`, `post_max_size = 70M`, `memory_limit = 256M`, `expose_php = Off`.

## 2. Files and settings

```sh
git clone https://github.com/OWNER/darearqam.git /var/www/darearqam
cd /var/www/darearqam
composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate
```

Keep a copy of `APP_KEY` somewhere safe, apart from the backups. Without it the saved keys of payment gateways and the
two-factor sign-ins cannot be read any more. Never make a new one on a server that is in use.

In `.env`:

| Setting                    | Value                                                                                                                                                              |
| -------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `APP_ENV`                  | `production`                                                                                                                                                       |
| `APP_DEBUG`                | `false`                                                                                                                                                            |
| `APP_URL`                  | The real address, with `https://`. Links in emails and QR codes use it, and no other address is answered                                                           |
| `DB_CONNECTION`, `DB_…`    | `mysql`, and a MySQL account that may use only this database                                                                                                       |
| `MAIL_…`                   | From your email provider. `MAIL_SCHEME` is `smtp` for port 587 and `smtps` for port 465; no other word works                                                       |
| `QUEUE_CONNECTION`         | `database`                                                                                                                                                         |
| `DB_QUEUE_RETRY_AFTER`     | `2000`. It must be longer than the longest work, which may take 30 minutes (erasing a madrasa)                                                                     |
| `SESSION_SECURE_COOKIE`    | `true`                                                                                                                                                             |
| `LOG_LEVEL`, `LOG_STACK`   | `warning` and `daily`                                                                                                                                              |
| `TRUSTED_PROXIES`          | Only if a proxy, load balancer or CDN stands in front: its address. Otherwise all visitors look like one person, and one who guesses passwords locks out everybody |
| `PLATFORM_DOMAIN`          | Only if every madrasa should have an address of its own, see [DOMAINS.md](DOMAINS.md)                                                                              |
| `ALLOW_DEMO_ON_PRODUCTION` | Stays `false`                                                                                                                                                      |

## 3. Database, pages, folders

```sh
php artisan migrate --force
npm ci && npm run build
php artisan storage:link
chown -R www-data:www-data storage bootstrap/cache
php artisan optimize
```

Run `php artisan optimize` again after every change in `.env`; until then the change has no effect.

**Never run `migrate:fresh`, `migrate:refresh`, `db:wipe` or the tests on a server that is in use.** They delete every
record.

The first account: put `BOOTSTRAP_ADMIN_EMAIL` and `BOOTSTRAP_ADMIN_PASSWORD` (14 characters or more) in `.env`, then

```sh
php artisan optimize:clear
php artisan db:seed --force
php artisan platform:owner THE_SAME_EMAIL
```

Take both lines out of `.env` again and run `php artisan optimize`. Sign in, and switch on two-factor sign-in at
`/settings/two-factor`. Do not run any seeder with "Demo" in its name: everyone can read those passwords.

## 4. The web server

```nginx
server {
    listen 80;
    server_name example.com www.example.com;
    return 301 https://$host$request_uri;
}

server {
    listen 443 ssl http2;
    server_name example.com www.example.com;

    ssl_certificate     /etc/letsencrypt/live/example.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/example.com/privkey.pem;

    root /var/www/darearqam/public;
    index index.php;
    charset utf-8;
    client_max_body_size 70M;
    server_tokens off;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    # Built files have a new name whenever they change.
    location /build/ {
        add_header Cache-Control "public, max-age=31536000, immutable";
        add_header X-Content-Type-Options nosniff;
        try_files $uri =404;
    }

    # Uploaded pictures are never run as a page.
    location /storage/ {
        add_header X-Content-Type-Options nosniff;
        add_header Content-Security-Policy "default-src 'none'; style-src 'unsafe-inline'";
        try_files $uri =404;
    }

    location = /index.php {
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_read_timeout 120s;
        include fastcgi_params;
        fastcgi_hide_header X-Powered-By;
    }

    # No other PHP file runs, and no hidden file is shown.
    location ~ \.php$ { return 404; }
    location ~ /\.(?!well-known) { return 404; }
}
```

The root is the folder `public`, never the folder above it: that one holds `.env` and the private files.

The software itself sends the security headers with every page: which scripts may run, no showing inside other websites,
and https only (`Strict-Transport-Security`, 180 days, sent only over https). If something of your own is refused by the
browser, set `CONTENT_SECURITY_POLICY=report` for a while: the browser then only complains in its console. Set
`HTTPS_ONLY_SECONDS=300` for the first days if you are not sure that https will stay.

## 5. The work it does by itself

Two lines in the crontab of the web server's user (`crontab -u www-data -e`):

```cron
* * * * * cd /var/www/darearqam && php artisan schedule:run >> /dev/null 2>&1
*/5 * * * * cd /var/www/darearqam && php artisan server:watch >> /dev/null 2>&1
```

The first line marks late fees, asks teachers for missing registers, sends reminders and attendance reports, checks online payments, removes what has expired,
and makes a backup every night. The second is for section 6. Set
`ATTENDANCE_ALERT_LOG_RETENTION_DAYS` for how long the log of attendance messages is kept; it is 180 days.

Long work, such as erasing a madrasa, brings its own longer time limit. One worker never stops, for emails and messages, as `/etc/systemd/system/darearqam-worker.service`:

```ini
[Unit]
Description=Dare Arqam worker
After=network.target mysql.service

[Service]
User=www-data
Restart=always
RestartSec=5
WorkingDirectory=/var/www/darearqam
ExecStart=/usr/bin/php artisan queue:work --tries=3 --timeout=120 --max-time=3600
TimeoutStopSec=1810

[Install]
WantedBy=multi-user.target
```

```sh
systemctl enable --now darearqam-worker
```

The page **Server** shows within 5 and 20 minutes when one of the two has stopped.

## 6. Being told when something breaks

Every five minutes `server:watch` looks whether the database answers and is up to date, whether the work of section 5 is
done, whether files can be saved, whether there is free space, and whether the last backup worked. If something stays
broken, every owner of the platform gets an email in their language within about ten minutes, again after a day if nobody
repaired it, and once more when it is in order. During `php artisan down` nobody is told anything.

Errors of the software are collected as well: only their kind, the line in the program and the page, never the message,
which can hold a person's data. New ones are sent at most once an hour. The page **Server** lists those of the last
7 days, and the log has the rest.

It has a line of its own in the crontab, keeps its notes in `storage/framework/watch` and sends its emails by itself, so
it still works when the scheduler, the worker or the database is what broke. It needs `MAIL_` settings that work: press
**Send me a test email** on the page **Server**, and look whether it arrives.

What it cannot tell is that the whole server is gone, or that its emails no longer leave. For that, let a service outside
open `https://your-domain.example/up` every few minutes and write to you when the answer is not 200. That address says no
when the database does not answer, or when `server:watch` has not run for 15 minutes; it never says why. There are many
such services, and some are free. Choosing one is up to you: this software calls none.

Madrasas get emails as well: every morning at 9 (Pakistan) their owners are told when a trial or plan ends or has ended, and
when an invoice is late. This goes through the scheduler and the worker of section 5. The first morning after an update it
tells everyone for whom something is due that day, so look at **Madrasas** and **Invoices** first and correct old dates.
Owners are also told when 90% of the room for files in their plan is used, once a month at most.

What the files of each madrasa take is counted every night at 01:30 (Pakistan). After the update that brought this in, run it
once by hand, so that the pages show it on the first day:

```bash
php artisan madrasa:count-files
```

## 7. Backups

The server makes one every night by itself, but only on its own disk. Set `BACKUP_SECOND_PLACE` and
`BACKUP_TEST_DATABASE` as [BACKUPS.md](BACKUPS.md) says, and try once to bring one back. Do this before real records are
entered.

## 8. Check it

1. `php artisan server:check`, and the page **Server** in the browser, which also checks https, the proxy and the largest
   file.
2. **Send me a test email** on the same page, and "Forgot password" with your own address: the email must arrive, and its link must begin with your address.
3. Open `http://` instead of `https://`: you must end at `https://`.
4. Open `/.env` and `/storage/`: both must say that nothing is there.
5. Sign in on a phone, add a test student with a photo, and print a page.

## 9. A new version

```sh
cd /var/www/darearqam
git log -1 --format=%h                  # write this down: the way back
php artisan down --retry=60
sudo -u www-data php artisan backup:run  # write its name down as well
git pull --ff-only
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan madrasa:migrate             # only does something where madrasas have their own databases
php artisan optimize
php artisan queue:restart
php artisan up
php artisan server:check
```

**Going back**, if the new version does not work: `php artisan down`. If the update had migrations, bring back the backup
you made, `sudo -u www-data php artisan backup:bring-back NAME`; what was entered since then is lost, so decide within
minutes, not days. Then `git checkout` the version you wrote down, the `composer` and `npm` lines again,
`php artisan optimize`, `cache:clear`, `queue:restart`, `up`.

## Still missing before real records

- A service outside that opens `/up` (section 6), and a try with the real email provider.
- A rehearsal of this guide on a test address, an update and a way back included.
- The live connection (Reverb), if news should appear without the short delay of the regular refresh. It is optional.
- WhatsApp and SMS were never tried with a real provider. What WhatsApp needs is in [ATTENDANCE.md](ATTENDANCE.md).

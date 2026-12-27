<?php

namespace App\Services;

use App\Models\User;
use App\Tenancy\MadrasaHost;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Mailer\Exception\UnsupportedSchemeException;
use Throwable;

/**
 * What a server needs before people rely on it, in words its owner understands. It only
 * looks: nothing is changed, and no password or key is ever part of an answer.
 */
class ServerCheck
{
    public const GOOD = 'good';

    /** Works, but should be better. */
    public const LOOK = 'look';

    /** Must be put right before real people use this server. */
    public const BAD = 'bad';

    public const SCHEDULER = 'scheduler';

    public const WORKER = 'worker';

    /** Minutes without a sign of life. The scheduler gives one every minute, the worker every five. */
    private const SILENT = [self::SCHEDULER => 5, self::WORKER => 20];

    /** A day, and some time for a server that was switched off at night. */
    private const BACKUP_HOURS = 30;

    /** It is tried every week. */
    private const TRIED_DAYS = 15;

    /** Parts of PHP that the software uses and not every server has. */
    private const PHP_PARTS = ['gd', 'intl'];

    /** The largest file a form takes, in megabytes: a book for the website. */
    private const LARGEST_FILE = 20;

    public static function beat(string $who): void
    {
        Cache::forever("server-beat.{$who}", now()->getTimestamp());
    }

    /**
     * @param  Request|null  $request  The visit that asks. From the command line some things cannot be seen.
     * @param  list<string>|null  $only  Look at these points only.
     * @return list<array{group: string, key: string, state: string, title: string, text: string}>
     */
    public function all(?Request $request = null, ?array $only = null): array
    {
        $groups = [
            'safety' => ['mode' => $this->mode(...), 'address' => $this->address(...), 'https' => $this->https(...), 'proxy' => $this->proxy(...),
                'policy' => $this->policy(...), 'demo' => $this->demoLogins(...), 'owners' => $this->owners(...)],
            'work' => ['scheduler' => $this->scheduler(...), 'worker' => $this->worker(...), 'failed' => $this->failedJobs(...), 'errors' => $this->errors(...),
                'email' => $this->email(...), 'watch' => $this->watch(...)],
            'data' => ['database' => $this->database(...), 'files' => $this->files(...), 'space' => $this->space(...), 'uploads' => $this->uploads(...),
                'php' => $this->phpParts(...),
                'backup' => $this->backup(...)],
        ];
        $found = [];

        foreach ($groups as $group => $checks) {
            foreach ($only === null ? $checks : array_intersect_key($checks, array_flip($only)) as $key => $check) {
                try {
                    $answer = $check($request);
                } catch (Throwable $exception) {
                    report($exception);
                    $answer = [self::BAD, __('This could not be checked. The reason is in the log of the server.')];
                }

                if ($answer !== null) {
                    $found[] = ['group' => $group, 'key' => $key, 'state' => $answer[0], 'title' => $this->titles()[$key], 'text' => $answer[1]];
                }
            }
        }

        return $found;
    }

    /** How many things must be put right. On a developer's computer nobody has to be told. */
    public function problems(?Request $request = null): int
    {
        return app()->environment('local') ? 0 : count(array_filter($this->all($request), fn (array $item): bool => $item['state'] === self::BAD));
    }

    /** @return array<string, string> */
    private function titles(): array
    {
        return [
            'mode' => __('Settings for the public'), 'address' => __('Web address'), 'https' => __('Secure connection (https)'),
            'proxy' => __('Visitors\' own addresses'), 'policy' => __('Protection in the browser'), 'demo' => __('Demo logins'),
            'owners' => __('Two-factor sign-in of owners'), 'scheduler' => __('Daily and hourly work'), 'worker' => __('Work in the background'),
            'failed' => __('Work that failed'), 'errors' => __('Errors of the software'), 'watch' => __('Messages when something breaks'), 'email' => __('Emails'), 'database' => __('Database'), 'files' => __('Folders for files'),
            'space' => __('Free space'), 'uploads' => __('Large files'), 'php' => __('Parts of PHP'), 'backup' => __('Backups'),
        ];
    }

    /** @return array{string, string} */
    private function mode(): array
    {
        return match (true) {
            (bool) config('app.debug') => [self::BAD, __('Error pages show the inside of the software. Set :setting on the server.', ['setting' => $this->code('APP_DEBUG=false')])],
            ! app()->isProduction() => [self::BAD, __('This server runs as a developer\'s computer. Set :setting before real people use it.', ['setting' => $this->code('APP_ENV=production')])],
            ! app()->configurationIsCached() => [self::LOOK, __('Run :command after every change of the settings. It makes every page faster.', ['command' => $this->code('php artisan optimize')])],
            default => [self::GOOD, __('The server runs with the settings for the public.')],
        };
    }

    /** @return array{string, string} */
    private function address(?Request $request): array
    {
        $url = $this->code((string) config('app.url'));

        return match (true) {
            ! MadrasaHost::hasMainAddress() => [self::BAD, __('Write the address of this website in :setting on the server. Links in emails use it, and until then any address is accepted.', ['setting' => $this->code('APP_URL')])],
            $request !== null && ! MadrasaHost::isMain($request->getHost()) => [self::LOOK, __('Links in emails lead to :url, but you are at another address now.', ['url' => $url])],
            default => [self::GOOD, __('Links in emails lead to :url.', ['url' => $url])],
        };
    }

    /** @return array{string, string} */
    private function https(?Request $request): array
    {
        $named = str_starts_with((string) config('app.url'), 'https://');

        return match (true) {
            ! $named => [self::BAD, __('Passwords and children\'s records travel readable. Get a certificate for the address, and begin :setting with https.', ['setting' => $this->code('APP_URL')])],
            $request !== null && ! $request->isSecure() => [self::BAD, $this->saysProxy($request)
                ? __('This visit looks like plain http to the software, because it does not know the proxy in front of it. See the next point.')
                : __('You came here over plain http. Let the web server send every visitor on to https.')],
            default => [self::GOOD, __('Visits are encrypted.')],
        };
    }

    /** @return array{string, string}|null */
    private function proxy(?Request $request): ?array
    {
        if ($request === null) {
            return null;
        }

        return match (true) {
            $this->saysProxy($request) && ! $request->isFromTrustedProxy() => [self::BAD, __('A proxy stands in front of this server, and all visitors look like one person. One who guesses passwords would then lock out everybody. Write the address of the proxy in :setting.', ['setting' => $this->code('TRUSTED_PROXIES')])],
            config('trustedproxy.proxies') === '*' => [self::LOOK, __('Every visitor is believed to be the proxy, and could pretend to be at another address. Write its own address in :setting, unless nobody can reach this server around it.', ['setting' => $this->code('TRUSTED_PROXIES')])],
            default => [self::GOOD, __('The server sees each visitor\'s own address: yours is :address.', ['address' => $this->code((string) $request->ip())])],
        };
    }

    private function saysProxy(Request $request): bool
    {
        return $request->headers->has('X-Forwarded-For') || $request->headers->has('X-Forwarded-Proto');
    }

    /** @return array{string, string} */
    private function policy(): array
    {
        return config('security.content_policy') === 'on'
            ? [self::GOOD, __('The browser runs only the software\'s own scripts.')]
            : [self::LOOK, __('The browser is not told which scripts to refuse. Set :setting on the server.', ['setting' => $this->code('CONTENT_SECURITY_POLICY=on')])];
    }

    /** @return array{string, string} */
    private function demoLogins(): array
    {
        // The addresses of the demo seeders. Their password stands in the source code.
        $count = User::query()->where('email', 'like', '%@darearqam.test')->where('is_active', true)->count();

        return $count === 0
            ? [self::GOOD, __('There are none.')]
            : [self::BAD, __('Demo logins that work: :count. Everyone can read their password. Remove them, or change their passwords and emails.', ['count' => $count])];
    }

    /** @return array{string, string} */
    private function owners(): array
    {
        $without = User::query()->where('is_platform_admin', true)->where('is_active', true)->get()
            ->reject(fn (User $user): bool => $user->hasEnabledTwoFactorAuthentication())->count();

        return $without === 0
            ? [self::GOOD, __('Every owner of the platform needs a second step to sign in.')]
            : [self::LOOK, __('Owners of the platform who sign in with only a password: :count. Their login opens every madrasa.', ['count' => $without])];
    }

    /** @return array{string, string} */
    private function scheduler(): array
    {
        return $this->alive(self::SCHEDULER)
            ? [self::GOOD, __('The server does its daily and hourly work.')]
            : [self::BAD, $this->lastSeen(self::SCHEDULER).' '.__('Reminders, reports and the check of online payments stand still. The server must run :command every minute.', ['command' => $this->code('php artisan schedule:run')])];
    }

    /** @return array{string, string} */
    private function worker(): array
    {
        if (config('queue.default') === 'sync') {
            return [self::LOOK, __('Emails and messages are sent while people wait for the page. Set :setting and run a worker.', ['setting' => $this->code('QUEUE_CONNECTION=database')])];
        }

        $waiting = Queue::size();

        return $this->alive(self::WORKER)
            ? [self::GOOD, $waiting === 0 ? __('A worker is running, and nothing waits.') : __('A worker is running. Waiting now: :count.', ['count' => $waiting])]
            : [self::BAD, $this->lastSeen(self::WORKER).' '.__('Emails and messages are not sent. Waiting now: :count. The server must keep :command running.', [
                'count' => $waiting, 'command' => $this->code('php artisan queue:work --tries=3'),
            ])];
    }

    /** Whether work that a page hands over is really done: by a worker, or at once. */
    public function worksInBackground(): bool
    {
        return config('queue.default') === 'sync' || $this->alive(self::WORKER);
    }

    private function alive(string $who): bool
    {
        return $this->lastBeat($who) >= now()->subMinutes(self::SILENT[$who])->getTimestamp();
    }

    /** Some caches give a number back as text. */
    private function lastBeat(string $who): int
    {
        $last = Cache::get("server-beat.{$who}");

        return is_numeric($last) ? (int) $last : 0;
    }

    private function lastSeen(string $who): string
    {
        $last = $this->lastBeat($who);

        return $last > 0
            ? __('Last seen :when.', ['when' => $this->ago(CarbonImmutable::createFromTimestamp($last))])
            : __('Not seen yet.');
    }

    /** @return array{string, string} */
    private function failedJobs(): array
    {
        $count = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;

        return $count === 0
            ? [self::GOOD, __('Nothing failed.')]
            : [self::LOOK, __('Emails, messages or reports that were given up: :count. See them with :command.', ['count' => $count, 'command' => $this->code('php artisan queue:failed')])];
    }

    /** @return array{string, string} */
    private function errors(): array
    {
        $kinds = app(ServerErrors::class)->lately();

        return $kinds === []
            ? [self::GOOD, __('None in the last :days days.', ['days' => ServerErrors::DAYS])]
            : [self::LOOK, __('Different ones in the last :days days: :count, the latest :when. They are listed below.', [
                'days' => ServerErrors::DAYS, 'count' => count($kinds), 'when' => $this->ago(CarbonImmutable::createFromTimestamp($kinds[0]['last'])),
            ])];
    }

    /** @return array{string, string} */
    private function watch(): array
    {
        $watch = app(ServerWatch::class);
        $last = $watch->lastLook();

        return match (true) {
            ! $watch->awake() => [self::BAD, ($last === null ? __('Not seen yet.') : __('Last seen :when.', ['when' => $this->ago(CarbonImmutable::createFromTimestamp($last))]))
                .' '.__('Nobody is told when something breaks. The server must run :command every five minutes.', ['command' => $this->code('php artisan server:watch')])],
            ! $this->emailsLeave() => [self::BAD, __('Nobody is told when something breaks, because no email leaves this server.')],
            default => [self::GOOD, __('The owners of the platform get an email when something on this server breaks.')],
        };
    }

    /** @return array{string, string} */
    private function email(): array
    {
        $from = (string) config('mail.from.address');

        return match (true) {
            $this->emailsLeave() && app(ServerWatch::class)->wasRefused() => [self::BAD, __('The last message to the owners about this server could not be sent. The cause is in the log of the server.')],
            ! $this->emailsLeave() => [self::BAD, __('No email leaves this server, so nobody can get a new password. Fill in the :setting settings.', ['setting' => $this->code('MAIL_')])],
            ! $this->mailerWorks() => [self::BAD, __('Every email fails, because :setting has a value that does not exist. Write smtp, or smtps for port 465.', ['setting' => $this->code('MAIL_SCHEME')])],
            $from === '' || preg_match('/@(your-domain\.example|example\.com)$/', $from) === 1 => [self::BAD, __('Emails have no sender. Write one in :setting.', ['setting' => $this->code('MAIL_FROM_ADDRESS')])],
            default => [self::GOOD, __('Emails are sent from :address. Whether they arrive you only see by sending one, for example with "Forgot password".', ['address' => $this->code($from)])],
        };
    }

    /** Whether an email goes anywhere but into a file on this server. */
    public function emailsLeave(): bool
    {
        return ! in_array(config('mail.default'), ['log', 'array'], true)
            && (config('mail.default') !== 'smtp' || config('mail.mailers.smtp.host') !== 'smtp.example.com');
    }

    /** Builds the way out without sending anything. */
    private function mailerWorks(): bool
    {
        try {
            app('mail.manager')->createSymfonyTransport((array) config('mail.mailers.'.config('mail.default')));

            return true;
        } catch (UnsupportedSchemeException) {
            return false;
        }
    }

    /** @return array{string, string} */
    private function database(): array
    {
        try {
            DB::connection()->select('select 1');
        } catch (Throwable) {
            return [self::BAD, __('The database does not answer. Nobody can sign in, and nothing can be saved.')];
        }

        $migrator = app('migrator');
        $waiting = count(array_diff(
            array_keys($migrator->getMigrationFiles([database_path('migrations'), ...$migrator->paths()])), $migrator->getRepository()->getRan(),
        ));

        return match (true) {
            $waiting > 0 => [self::BAD, __('Updates of the database that were not run: :count. Make a backup, then run :command.', ['count' => $waiting, 'command' => $this->code('php artisan migrate')])],
            DB::connection()->getDriverName() === 'sqlite' => [self::LOOK, __('The database is one small file, meant for trying things out. Use MySQL for real madrasas.')],
            default => [self::GOOD, __('The database is up to date.')],
        };
    }

    /** @return array{string, string} */
    private function files(): array
    {
        $closed = array_filter([storage_path('app'), storage_path('framework'), storage_path('logs'), base_path('bootstrap/cache')], fn (string $path): bool => ! is_writable($path));

        return match (true) {
            $closed !== [] => [self::BAD, __('The software may not write in these folders: :folders.', [
                'folders' => $this->code(implode(', ', array_map(fn (string $path): string => str_replace('\\', '/', ltrim(substr($path, strlen(base_path())), '/\\')), $closed))),
            ])],
            array_filter(array_keys((array) config('filesystems.links')), fn (string $link): bool => ! file_exists($link)) !== [] => [self::BAD, __('Logos and pictures are not shown. Run :command once.', ['command' => $this->code('php artisan storage:link')])],
            default => [self::GOOD, __('Files can be saved and shown.')],
        };
    }

    /** @return array{string, string}|null */
    private function space(): ?array
    {
        $free = function_exists('disk_free_space') ? @disk_free_space(storage_path()) : false;

        if ($free === false) {
            return null;
        }

        $gigabytes = $free / 1024 ** 3;
        $text = __('Free for files: :size GB.', ['size' => number_format($gigabytes, $gigabytes < 10 ? 1 : 0)]);

        return match (true) {
            $gigabytes < 1 => [self::BAD, $text.' '.__('When it is full, nothing can be saved any more.')],
            $gigabytes < 5 => [self::LOOK, $text.' '.__('Make room before it is full.')],
            default => [self::GOOD, $text],
        };
    }

    /** @return array{string, string} */
    private function phpParts(): array
    {
        $missing = array_filter(self::PHP_PARTS, fn (string $part): bool => ! $this->hasPart($part));
        $names = ['parts' => $this->code(implode(', ', $missing))];

        return match (true) {
            in_array('gd', $missing, true) => [self::BAD, __('Photos cannot be saved. Install for PHP: :parts.', $names)],
            $missing !== [] => [self::LOOK, __('Hijri dates are missing or only close. Install for PHP: :parts.', $names)],
            default => [self::GOOD, __('Photos and Hijri dates work.')],
        };
    }

    protected function hasPart(string $part): bool
    {
        return extension_loaded($part);
    }

    /** @return array{string, string}|null */
    private function uploads(?Request $request): ?array
    {
        // The command line has settings of its own, which say nothing about the website.
        if ($request === null) {
            return null;
        }

        $limit = min(array_filter([ini_parse_quantity((string) ini_get('upload_max_filesize')), ini_parse_quantity((string) ini_get('post_max_size'))]) ?: [PHP_INT_MAX]);
        $sizes = ['limit' => (int) floor($limit / 1024 ** 2), 'needed' => self::LARGEST_FILE];

        return $limit >= self::LARGEST_FILE * 1024 ** 2
            ? [self::GOOD, __('Files up to :needed MB are accepted.', $sizes)]
            : [self::LOOK, __('The server takes files up to :limit MB, but a book for the website may have :needed MB. Raise :settings.', [...$sizes, 'settings' => $this->code('upload_max_filesize, post_max_size')])];
    }

    /** @return array{string, string} */
    private function backup(): array
    {
        $place = app(SiteBackup::class)->place();
        $name = $place->names()[0] ?? null;
        if ($name === null) {
            return [self::BAD, __('There is no backup yet. The server makes one every night. To make one now, run :command.', ['command' => $this->code('php artisan backup:run')])];
        }

        [$made, $notes, $failed] = [$place->madeAt($name), $place->notes($name), $place->failedAt()];
        $last = __('The last backup was made :when.', ['when' => $this->ago($made)]);
        $tried = collect($place->names())->map(fn (string $name): array => $place->notes($name))->first(fn (array $notes): bool => isset($notes['tried_at']));

        return match (true) {
            $failed !== null => [self::BAD, $last.' '.__('The last try, :when, did not work. The cause is in the log of the server.', ['when' => $this->ago($failed)])],
            $made->lt(now()->subHours(self::BACKUP_HOURS)) => [self::BAD, $last.' '.__('It should be from last night. The cause is in the log of the server.')],
            ($tried['tried_well'] ?? null) === false => [self::BAD, $last.' '.__('Bringing one back as a test did not work, so do not rely on them. The cause is in the log of the server.')],
            config('backup.second_place') === null => [self::LOOK, $last.' '.__('It is only on this server, and is lost together with it. Set :setting to a folder on another disk or computer.', ['setting' => $this->code('BACKUP_SECOND_PLACE')])],
            ! isset($notes['copied_at']) => [self::BAD, $last.' '.__('It could not be copied to the second place. The cause is in the log of the server.')],
            $tried === null || CarbonImmutable::parse($tried['tried_at'])->lt(now()->subDays(self::TRIED_DAYS)) => [self::LOOK, $last.' '.__('Nobody knows yet whether it can be brought back. Set :setting to the name of an empty database, then the server tries it every week.', ['setting' => $this->code('BACKUP_TEST_DATABASE')])],
            default => [self::GOOD, $last.' '.__('It is in two places, and bringing one back as a test worked :when.', ['when' => $this->ago(CarbonImmutable::parse($tried['tried_at']))])],
        };
    }

    private function ago(CarbonImmutable $moment): string
    {
        return $moment->settings(['locale' => app()->getLocale()])->diffForHumans();
    }

    /** Kept in one piece and from left to right, also in an Urdu or Arabic sentence. */
    private function code(string $text): string
    {
        return "\u{2066}{$text}\u{2069}";
    }
}

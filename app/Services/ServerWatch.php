<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\ServerNews;
use App\Tenancy\PlatformDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Throwable;

/**
 * Tells the platform's owners when something on the server breaks, and when it is in order
 * again. It relies on nothing it watches: not on the scheduler, the worker, the cache or the
 * database. Its notes are in a file, with the owners' addresses, encrypted.
 */
class ServerWatch
{
    /** What can break by itself. How the server was set up is on the page Server only. */
    private const WATCHED = ['database', 'scheduler', 'worker', 'files', 'space', 'backup'];

    /** Seconds something must stay broken before anybody is told: an update stops things for a moment. */
    private const PATIENCE = 4 * 60;

    /** Still broken: say it again after a day. */
    private const AGAIN = 24 * 3600;

    /** Errors of the software are collected, and told at most once in this time. */
    private const ERRORS_EVERY = 3600;

    /** It runs every five minutes. */
    private const SILENT = 15 * 60;

    public function __construct(private readonly ServerCheck $checks, private readonly ServerErrors $errors) {}

    /** One look. Gives what was told, or null where nobody is to be told. */
    public function look(): ?string
    {
        if (app()->environment('local') || config('watch.folder') === null) {
            return null;
        }

        $lock = $this->lock();
        if ($lock === null) {
            return '';
        }

        try {
            return $this->lookNow();
        } finally {
            fclose($lock);
        }
    }

    /** Whether somebody would be told if something broke now. */
    public function awake(): bool
    {
        return ($this->notes()['ran_at'] ?? 0) >= now()->getTimestamp() - self::SILENT;
    }

    /** When it looked last. Null: never. */
    public function lastLook(): ?int
    {
        return $this->notes()['ran_at'] ?? null;
    }

    /**
     * For the address /up, which anybody may ask: it says yes or no, and not why.
     *
     * @throws ServerNotWell
     */
    public function mustBeWell(): void
    {
        // Never seen: this server was not set up to be watched.
        if (! $this->databaseAnswers() || ($this->lastLook() !== null && ! $this->awake())) {
            throw new ServerNotWell;
        }
    }

    /** The last message could not be sent. */
    public function wasRefused(): bool
    {
        return ($this->notes()['refused_at'] ?? 0) >= now()->getTimestamp() - self::AGAIN;
    }

    /** An email of the same kind to one owner, to see that it arrives. */
    public function try(User $owner): void
    {
        $this->send((string) $owner->email, $owner->locale, fn (): ServerNews => new ServerNews([], [], [], true));

        if ($this->wasRefused() && ($lock = $this->lock()) !== null) {
            $this->write(array_diff_key($this->notes(), ['refused_at' => true]));
            fclose($lock);
        }
    }

    private function lookNow(): string
    {
        $notes = [...['troubles' => [], 'errors_told' => 0, 'told' => []], ...$this->notes()];
        $now = $notes['ran_at'] = now()->getTimestamp();

        // Closed on purpose, for example for an update: then the work stands still.
        if (app()->isDownForMaintenance()) {
            $this->write($notes);

            return '';
        }

        $before = $notes;
        $answers = $this->databaseAnswers();
        if ($answers) {
            $notes['owners'] = Crypt::encrypt(User::query()->onPlatform()->orderBy('id')->get()
                ->map(fn (User $owner): array => [(string) $owner->email, $owner->locale])->all());
        }

        $states = array_column($this->checks->all(null, $answers ? self::WATCHED : ['database']), 'state', 'key');
        [$broken, $well] = [[], []];
        foreach ($states as $key => $state) {
            $trouble = $notes['troubles'][$key] ?? null;
            if ($state !== ServerCheck::BAD) {
                if (($trouble['told'] ?? null) !== null) {
                    $well[] = $key;
                }
                unset($notes['troubles'][$key]);

                continue;
            }
            $trouble ??= ['since' => $now, 'told' => null];
            if ($trouble['told'] === null ? $now - $trouble['since'] >= self::PATIENCE : $now - $trouble['told'] >= self::AGAIN) {
                $broken[] = $key;
                $trouble['told'] = $now;
            }
            $notes['troubles'][$key] = $trouble;
        }

        $errors = [];
        if ($now - $notes['errors_told'] >= self::ERRORS_EVERY) {
            $errors = array_values(array_filter($this->errors->lately(), fn (array $kind): bool => $kind['last'] >= ($notes['told'][$this->idOf($kind)] ?? 0) + self::AGAIN));
        }
        if ($errors !== []) {
            $notes['errors_told'] = $now;
            foreach ($errors as $kind) {
                $notes['told'][$this->idOf($kind)] = $now;
            }
        }
        $notes['told'] = array_filter($notes['told'], fn (int $told): bool => $told >= $now - ServerErrors::DAYS * 86400);
        $this->errors->tidy();

        // Written down first: if that is not possible, one message every five minutes would follow.
        $this->write($notes);
        if ($broken === [] && $well === [] && $errors === []) {
            return '';
        }

        try {
            $this->tell($notes, $broken, $well, $errors);
        } catch (Throwable $exception) {
            // Nothing was told, so it is tried again next time.
            $this->write([...$before, 'owners' => $notes['owners'] ?? null, 'troubles' => $this->untold($notes['troubles'], $before['troubles'], $well), 'refused_at' => $now]);

            throw $exception;
        }
        unset($notes['refused_at']);
        $this->write($notes);

        return implode(', ', [...$broken, ...array_map(fn (string $key): string => "{$key} again in order", $well), ...($errors === [] ? [] : [count($errors).' kinds of errors'])]);
    }

    /**
     * @param  array<string, array{since: int, told: int|null}>  $now
     * @param  array<string, array{since: int, told: int|null}>  $before
     * @param  list<string>  $well
     * @return array<string, array{since: int, told: int|null}>
     */
    private function untold(array $now, array $before, array $well): array
    {
        foreach ($now as $key => $trouble) {
            $now[$key] = ['since' => $trouble['since'], 'told' => $before[$key]['told'] ?? null];
        }

        return [...$now, ...array_intersect_key($before, array_flip($well))];
    }

    /**
     * @param  array<string, mixed>  $notes
     * @param  list<string>  $broken
     * @param  list<string>  $well
     * @param  list<array{what: string, place: string, page: string|null, count: int, first: int, last: int}>  $errors
     */
    private function tell(array $notes, array $broken, array $well, array $errors): void
    {
        $owners = isset($notes['owners']) ? Crypt::decrypt($notes['owners']) : [];
        if ($owners === []) {
            throw new RuntimeException('Something on the server is broken, and there is no owner of the platform who could be told.');
        }

        [$sent, $refused] = [0, null];
        foreach ($owners as [$email, $locale]) {
            try {
                $this->send($email, $locale, function () use ($broken, $well, $errors): ServerNews {
                    $items = array_column($this->checks->all(null, [...$broken, ...$well]), null, 'key');
                    $of = fn (array $keys): array => array_values(array_intersect_key($items, array_flip($keys)));

                    return new ServerNews($of($broken), $of($well), $errors);
                });
                $sent++;
            } catch (Throwable $exception) {
                $refused = $exception;
            }
        }
        // One address that is wrong must not bring the others the same message again and again.
        if ($sent === 0 && $refused !== null) {
            throw $refused;
        }
        if ($refused !== null) {
            report($refused);
        }
    }

    /**
     * At once and by this program itself: a worker may not be there.
     *
     * @param  callable(): ServerNews  $news  Made while the reader's language is set.
     */
    private function send(string $email, ?string $locale, callable $news): void
    {
        $before = app()->getLocale();
        app()->setLocale($locale ?? (string) config('app.locale'));
        try {
            Notification::route('mail', $email)->notifyNow($news()->locale(app()->getLocale()));
        } finally {
            app()->setLocale($before);
        }
    }

    private function databaseAnswers(): bool
    {
        try {
            PlatformDatabase::connection()->select('select 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /** @param array{what: string, place: string} $kind */
    private function idOf(array $kind): string
    {
        return "{$kind['what']} {$kind['place']}";
    }

    /** @return array<string, mixed> */
    private function notes(): array
    {
        $path = config('watch.folder').'/notes.json';

        return config('watch.folder') !== null && is_file($path) ? (array) json_decode((string) @file_get_contents($path), true) : [];
    }

    /** @param array<string, mixed> $notes */
    private function write(array $notes): void
    {
        $path = config('watch.folder').'/notes.json';
        $text = json_encode($notes, JSON_THROW_ON_ERROR);
        if (file_put_contents("{$path}.part", $text) !== strlen($text) || ! rename("{$path}.part", $path)) {
            throw new RuntimeException('The notes of server:watch cannot be written. Look at the rights and the free space of storage/framework.');
        }
    }

    /** @return resource|null */
    private function lock()
    {
        $folder = config('watch.folder');
        if (! is_dir($folder)) {
            mkdir($folder, 0700, true);
        }
        $file = fopen("{$folder}/lock", 'c') ?: throw new RuntimeException('The notes of server:watch cannot be written.');
        if (flock($file, LOCK_EX | LOCK_NB)) {
            return $file;
        }
        fclose($file);

        return null;
    }
}

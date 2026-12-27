<?php

namespace App\Services;

use App\Models\PlatformAuditLog;
use App\Models\Tenant;
use App\Tenancy\MadrasaDatabases;
use App\Tenancy\PlatformDatabase;
use Closure;
use Generator;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Finder\Finder;
use Throwable;

/**
 * Backups of everything: every database and every uploaded file. Not in them are the
 * settings in .env, and above all APP_KEY, without which some saved values cannot be read.
 *
 * A backup holds all people's data, so its folder needs the same care as the database.
 */
class SiteBackup
{
    /** On the private disk, and the only folder there that is not part of a backup itself. */
    public const FOLDER = 'backups/site';

    private const DISKS = ['private', 'public'];

    /** Names the database that is being used for trying, so that what is left of a try can be removed. */
    private const TRY_NOTE = 'trying.json';

    public function __construct(private readonly DatabaseCopy $databases, private readonly MadrasaDatabaseBuilder $builder) {}

    public function place(): BackupPlace
    {
        return new BackupPlace(str_replace('\\', '/', Storage::disk('private')->path(self::FOLDER)));
    }

    public function secondPlace(): ?BackupPlace
    {
        $folder = config('backup.second_place');
        if ($folder === null) {
            return null;
        }
        // A disk that is not connected must not become a folder on this one.
        if (! is_dir($folder)) {
            throw new RuntimeException("The second place {$folder} is not there. Is the disk connected?");
        }

        return new BackupPlace(rtrim(str_replace('\\', '/', $folder), '/'));
    }

    /** Makes a backup, copies it to the second place and removes old ones. Gives its name. */
    public function run(): string
    {
        return $this->alone(function (): string {
            try {
                $name = $this->make();
            } catch (Throwable $exception) {
                // The page Server reads it, and server:watch tells the owners.
                $this->place()->failed(true);

                throw $exception;
            }
            $this->place()->failed(false);
            $this->copy($name);
            try {
                $this->place()->tidy((int) config('backup.keep_days'), (int) config('backup.keep_weeks'));
            } catch (Throwable $exception) {
                // Old ones stay a day longer. The new one is good.
                report($exception);
            }

            return $name;
        });
    }

    /**
     * Brings a backup back into the empty database for trying, compares it with the
     * original and empties it again. Also reads every kept file.
     */
    public function try(?string $name = null): string
    {
        return $this->alone(function () use ($name): string {
            $place = $this->place();
            $name ??= $place->names()[0] ?? throw new RuntimeException('There is no backup yet.');
            if (! in_array($name, $place->names(), true)) {
                throw new RuntimeException("There is no backup {$name}.");
            }
            $database = (string) config('backup.test_database');
            if ($database === '') {
                throw new RuntimeException('Write the name of an empty database in BACKUP_TEST_DATABASE first.');
            }
            try {
                $this->tryIn($database, $name);
                $well = true;
            } finally {
                $place->note($name, ['tried_at' => now()->toIso8601String(), 'tried_well' => $well ?? false]);
            }

            return $name;
        });
    }

    /** Whether something would be lost by bringing a backup back. */
    public function inUse(): bool
    {
        return ! $this->databases->isEmpty(PlatformDatabase::connection());
    }

    /**
     * Puts the whole site back as it was. What is there now is saved first, as a backup
     * of its own. Files that came later stay.
     *
     * @return array{before: string|null, files: int} the backup of what was there, and how many files were put back
     */
    public function bringBack(string $name, ?BackupPlace $from = null): array
    {
        return $this->alone(function () use ($name, $from): array {
            $place = $from ?? $this->place();
            $place->verify($name);
            $copies = $place->contents($name)['databases'];
            if (count($copies) > 1 && ! MadrasaDatabases::enabled()) {
                throw new RuntimeException('In this backup madrasas have databases of their own. Set MADRASA_OWN_DATABASES=true first; see docs/SEPARATE_DATABASES.md.');
            }

            $platform = PlatformDatabase::connection();
            $before = $this->databases->isEmpty($platform) ? null : $this->make();
            foreach ($copies as $copy) {
                $target = $copy['main'] ? $platform : $this->ownDatabase($platform, $copy['name']);
                try {
                    if (! $this->databases->isEmpty($target)) {
                        $this->databases->clear($target);
                    }
                    $this->databases->read($place->pathOf($name, $copy['file']), $target);
                    $this->compare($target, $copy);
                } catch (Throwable $exception) {
                    report($exception);

                    throw new RuntimeException("The database {$target->getDatabaseName()} is not complete now. Keep the website closed and bring back ".($before ?? 'the backup').' again. The cause is in the log.');
                }
            }

            $files = 0;
            foreach ($place->files($name) as $file) {
                $files += (int) $this->putBack($place, $file);
            }
            try {
                PlatformAuditLog::record(null, 'site_brought_back', $name);
            } catch (Throwable $exception) {
                // The backup can be older than the table for this.
                report($exception);
            }

            return ['before' => $before, 'files' => $files];
        });
    }

    private function tryIn(string $database, string $name): void
    {
        [$place, $platform] = [$this->place(), PlatformDatabase::connection()];
        if (in_array(strtolower($database), array_map(strtolower(...), [(string) $platform->getDatabaseName(), ...$this->ownDatabases()]), true)) {
            throw new RuntimeException("The database {$database} is in use. Trying a backup needs one of its own.");
        }

        $empty = $this->databases->beside($platform, $database, 'backup_try');
        $note = $place->pathOfOwn(self::TRY_NOTE);
        if (! $this->databases->isEmpty($empty)) {
            // Only what an earlier try left behind may be removed.
            if (! is_file($note) || json_decode((string) file_get_contents($note), true) !== $database) {
                throw new RuntimeException("The database {$database} is not empty, so nothing was done.");
            }
            $this->databases->clear($empty);
        }

        try {
            file_put_contents($note, json_encode($database));
            $place->verify($name);
            foreach ($place->contents($name)['databases'] as $copy) {
                $this->databases->read($place->pathOf($name, $copy['file']), $empty);
                $this->compare($empty, $copy);
                $this->databases->clear($empty);
            }
        } finally {
            $this->databases->clear($empty);
            if (is_file($note)) {
                unlink($note);
            }
        }
    }

    private function make(): string
    {
        $place = $this->place();
        $last = $place->names()[0] ?? null;
        $place->begin($name = now()->format('Ymd-His'));

        try {
            $copies = [];
            $platform = PlatformDatabase::connection();
            // The platform's comes last, so it knows every account that a madrasa's records name.
            foreach ([...$this->ownDatabases(), null] as $own) {
                $from = $own === null ? $platform : $this->databases->beside($platform, $own, 'backup_own');
                $called = $own ?? pathinfo((string) $platform->getDatabaseName(), PATHINFO_FILENAME);
                $path = $place->pathOf($name, $file = "{$called}.{$this->databases->ending($from)}");
                $inside = $this->databases->write($from, $path);
                $copies[] = ['name' => $called, 'main' => $own === null, 'file' => $file, 'bytes' => (int) filesize($path), 'sha256' => BackupPlace::sum($path), ...$inside];
            }
            $place->finish($name, ['databases' => $copies, 'files' => $place->listFiles($name, $this->keepFiles($place, $last))]);
        } catch (Throwable $exception) {
            $place->remove($name);

            throw $exception;
        }

        return $name;
    }

    /** @return Generator<int, array{disk: string, path: string, bytes: int, changed: int, sha256: string}> */
    private function keepFiles(BackupPlace $place, ?string $last): Generator
    {
        // A file that looks the same as yesterday is not read again.
        $known = [];
        try {
            foreach ($last === null ? [] : $place->files($last) as $file) {
                $known["{$file['disk']}/{$file['path']}"] = $file;
            }
        } catch (Throwable $exception) {
            // Then every file is read again.
            report($exception);
            $known = [];
        }

        foreach (self::DISKS as $disk) {
            $root = Storage::disk($disk)->path('');
            if (! is_dir($root)) {
                continue;
            }
            $found = Finder::create()->files()->in($root)->ignoreDotFiles(false)->ignoreVCS(false);
            foreach ($disk === 'private' ? $found->exclude(self::FOLDER) : $found as $file) {
                $path = str_replace('\\', '/', $file->getRelativePathname());
                clearstatcache(true, $file->getPathname());
                [$bytes, $changed] = [@filesize($file->getPathname()), @filemtime($file->getPathname())];
                $before = $known["{$disk}/{$path}"] ?? null;
                if ($before !== null && $before['bytes'] === $bytes && $before['changed'] === $changed && $place->has($before['sha256'], $bytes)) {
                    yield $before;
                } elseif (($kept = $place->keep($file->getPathname())) !== null) {
                    yield ['disk' => $disk, 'path' => $path, 'bytes' => $kept['bytes'], 'changed' => (int) $changed, 'sha256' => $kept['sha256']];
                }
            }
        }
    }

    private function copy(string $name): void
    {
        if (config('backup.second_place') === null) {
            return;
        }

        try {
            $second = $this->secondPlace() ?? throw new RuntimeException('There is no second place.');
            $this->place()->copyTo($second, $name);
            $second->tidy((int) config('backup.keep_days'), (int) config('backup.keep_weeks'));
            $this->place()->note($name, ['copied_at' => now()->toIso8601String()]);
        } catch (Throwable $exception) {
            // The backup on this server is good, and is worth keeping.
            report($exception);
        }
    }

    /** @param array{disk: string, path: string, bytes: int, changed: int, sha256: string} $file */
    private function putBack(BackupPlace $place, array $file): bool
    {
        if (! in_array($file['disk'], self::DISKS, true) || preg_match('#(^|/)\.\.(/|$)#', $file['path']) === 1) {
            throw new RuntimeException('The list of files names a place outside the folders of the site.');
        }
        $path = Storage::disk($file['disk'])->path($file['path']);
        if (is_file($path) && filesize($path) === $file['bytes'] && BackupPlace::sum($path) === $file['sha256']) {
            return false;
        }
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }
        if (! copy($place->pathOfFile($file['sha256']), $path)) {
            throw new RuntimeException('The records are back, but a file could not be put back. Look at the rights of storage/app, then do it again.');
        }
        touch($path, $file['changed']);

        return true;
    }

    /** @param array{name: string, content: string} $copy */
    private function compare(Connection $connection, array $copy): void
    {
        $again = $this->place()->pathOfOwn('compare.'.$this->databases->ending($connection));
        try {
            if ($this->databases->write($connection, $again)['content'] !== $copy['content']) {
                throw new RuntimeException("What came back of {$copy['name']} is not the same as the backup.");
            }
        } finally {
            if (is_file($again)) {
                unlink($again);
            }
        }
    }

    /** @return list<string> Databases of madrasas that have one of their own. */
    private function ownDatabases(): array
    {
        // Also while the setting is off: their records are there all the same. Before an
        // update the database can be older than this column.
        return PlatformDatabase::connection()->getSchemaBuilder()->hasColumn('tenants', 'database_state')
            ? array_values(PlatformDatabase::table('tenants')->where('database_state', MadrasaDatabases::OWN)->whereNotNull('database_name')->orderBy('id')->pluck('database_name')->map(strval(...))->all())
            : [];
    }

    private function ownDatabase(Connection $platform, string $name): Connection
    {
        $madrasa = preg_match('/_t(\d{6,})$/', $name, $parts) === 1 ? (int) $parts[1] : 0;
        if ($name !== $this->builder->nameFor((new Tenant)->forceFill(['id' => $madrasa]))) {
            throw new RuntimeException("“{$name}” is not the name of a madrasa's database here. The platform's database must have the same name as before.");
        }
        if ($platform->getDriverName() !== 'sqlite') {
            $platform->getPdo()->exec("CREATE DATABASE IF NOT EXISTS `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        }

        return $this->databases->beside($platform, $name, 'backup_own');
    }

    /**
     * Two at once would remove each other's files.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    private function alone(Closure $work): mixed
    {
        // Not in the cache: that can be in the database that is being replaced.
        $lock = $this->place()->lock();
        if ($lock === null) {
            throw new RuntimeException('A backup is being made or tried at this moment. Wait until it is done.');
        }

        try {
            return $work();
        } finally {
            fclose($lock);
        }
    }

    /** Whether a backup is being made or tried now. */
    public function busy(): bool
    {
        return $this->place()->busy();
    }
}

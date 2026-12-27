<?php

namespace App\Services;

use App\Models\Tenant;
use App\Tenancy\PlatformDatabase;
use Closure;
use Generator;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * The last copy of a madrasa before it is erased: each row and each file that
 * will go, in one folder that needs no other program to read. A backup counts
 * only after it was read back and was the same as the records.
 *
 * The folder is private and holds everything about the madrasa's people, so it
 * needs the same care as the database. MadrasaReturn can bring it back.
 */
class MadrasaBackup
{
    /** Rows of the platform that are about one madrasa's people and addresses, and go with it. */
    public const PLATFORM_ROWS = ['tenant_user', 'tenant_invitations', 'tenant_domains', 'user_approval_logs', 'madrasa_codes'];

    /** Files that show what was paid. They stay with the payments. */
    private const KEPT_FILES = 'plan-payments';

    private const LIST = 'backup.json';

    public function __construct(private readonly MadrasaDatabaseBuilder $builder, private readonly MadrasaRows $rows) {}

    /**
     * @param  Connection  $records  Where the madrasa works: the shared database or its own.
     * @return string the folder
     */
    public function make(Tenant $madrasa, Connection $records): string
    {
        $disk = $this->disk();
        $folder = sprintf('backups/madrasa-%06d-%s', $madrasa->id, now()->format('Ymd-His'));
        if ($disk->directoryExists($folder)) {
            throw new RuntimeException("{$folder} is there already.");
        }

        try {
            $disk->makeDirectory("{$folder}/rows");
            $sources = $this->sources($madrasa, $records);
            $tables = [];
            foreach ($sources as $table => [$connection, $rows]) {
                $tables[$table] = $this->write($connection, $rows(), $table, $folder);
            }
            $disk->put("{$folder}/".self::LIST, json_encode([
                'version' => 1,
                'madrasa' => ['id' => $madrasa->id, 'name' => $madrasa->name],
                'own_database' => $madrasa->hasOwnDatabase(),
                'made_at' => now()->toIso8601String(),
                'last_migration' => PlatformDatabase::table('migrations')->orderByDesc('id')->value('migration'),
                'tables' => $tables,
                'files' => $this->copyFiles($madrasa, $folder),
            ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            $this->verify($folder);
            foreach ($sources as $table => [$connection, $rows]) {
                if (! $this->same($connection, $rows(), $table, $folder)) {
                    throw new RuntimeException("{$table}: the backup is not the same as the records.");
                }
            }
        } catch (Throwable $exception) {
            $this->remove($folder);

            throw $exception;
        }

        return $folder;
    }

    /**
     * The backup's own list of what is in it.
     *
     * @return array{madrasa: array{id: int, name: string}, own_database: bool, tables: array<string, array{rows: int, sha256: string}>, files: list<array{disk: string, path: string, bytes: int, sha256: string}>}
     */
    public function contents(string $folder): array
    {
        return json_decode((string) $this->disk()->get("{$folder}/".self::LIST), true, flags: JSON_THROW_ON_ERROR);
    }

    /** Reads the whole backup, and fails when anything is not as its list says. */
    public function verify(string $folder): void
    {
        $list = $this->contents($folder);

        foreach ($list['tables'] as $table => $noted) {
            [$total, $hash] = [0, hash_init('sha256')];
            foreach ($this->lines($folder, $table) as $line) {
                hash_update($hash, $line);
                $total++;
            }
            if ($total !== $noted['rows'] || hash_final($hash) !== $noted['sha256']) {
                throw new RuntimeException("{$folder}: the rows of {$table} are damaged.");
            }
        }
        foreach ($list['files'] as $file) {
            $copy = "{$folder}/files/{$file['disk']}/{$file['path']}";
            if (! $this->disk()->exists($copy) || self::sum($this->disk(), $copy) !== $file['sha256']) {
                throw new RuntimeException("{$folder}: a file is missing or damaged.");
            }
        }
    }

    /**
     * Whether the rows are the ones in the backup, value for value.
     *
     * @param  bool  $known  Look only at columns the backup has. The tables may have got more since.
     */
    public function same(Connection $connection, Builder $rows, string $table, string $folder, bool $known = false): bool
    {
        $lines = $this->lines($folder, $table);
        $same = true;
        $this->rows->inOrder($connection, $rows, $table, 1000, function (Collection $some) use ($lines, $known, &$same): void {
            foreach ($some as $row) {
                $line = $lines->valid() ? $lines->current() : '{}';
                $values = $known ? array_intersect_key((array) $row, json_decode($line, true)) : (array) $row;
                $same = $same && self::line($values) === $line;
                $lines->next();
            }
        });

        return $same && ! $lines->valid();
    }

    /** @return Generator<int, array<string, mixed>> */
    public function rows(string $folder, string $table): Generator
    {
        foreach ($this->lines($folder, $table) as $line) {
            yield json_decode($line, true, flags: JSON_THROW_ON_ERROR);
        }
    }

    /**
     * @param  array{disk: string, path: string, bytes: int, sha256: string}  $file
     * @return resource
     */
    public function stream(string $folder, array $file)
    {
        return $this->disk()->readStream("{$folder}/files/{$file['disk']}/{$file['path']}") ?? throw new RuntimeException('A file of the backup cannot be read.');
    }

    /** @return list<string> The madrasa's files on a disk, without the ones that are kept. */
    public function files(string $disk, Tenant $madrasa): array
    {
        $own = "tenants/{$madrasa->id}/";

        return array_values(array_filter(Storage::disk($disk)->allFiles($own),
            fn (string $path): bool => str_starts_with($path, $own) && ! str_starts_with($path, $own.self::KEPT_FILES.'/')));
    }

    /** Its folders on a disk, without the one that is kept. */
    public function removeFolders(string $disk, Tenant $madrasa): void
    {
        $own = "tenants/{$madrasa->id}";
        foreach (array_diff(Storage::disk($disk)->directories($own), ["{$own}/".self::KEPT_FILES]) as $folder) {
            Storage::disk($disk)->deleteDirectory($folder);
        }
        if (Storage::disk($disk)->allFiles($own) === []) {
            Storage::disk($disk)->deleteDirectory($own);
        }
    }

    public function remove(string $folder): void
    {
        if (preg_match('#^backups/madrasa-\d{6,}-\d{8}-\d{6}$#', $folder) !== 1) {
            throw new RuntimeException("{$folder} is not a backup of a madrasa.");
        }
        $this->disk()->deleteDirectory($folder);
    }

    /**
     * Everyone the madrasa's records are about. Whether someone's account goes
     * with it is decided when it is erased.
     *
     * @return list<int>
     */
    private function people(Tenant $madrasa, Connection $records): array
    {
        $listed = $madrasa->hasOwnDatabase() ? $records->table('users')->pluck('id') : collect();

        return array_values($listed->merge($this->rows->people($records, $madrasa))
            ->merge(PlatformDatabase::table('tenant_user')->where('tenant_id', $madrasa->id)->pluck('user_id'))
            ->merge(PlatformDatabase::table('user_approval_logs')->where('tenant_id', $madrasa->id)->pluck('user_id'))
            ->merge(PlatformDatabase::table('users')->where('registration_tenant_id', $madrasa->id)->pluck('id'))
            ->push($madrasa->applied_by_id)->filter()->map(fn (mixed $id): int => (int) $id)->unique()->sort()->all());
    }

    /** @return array<string, array{Connection, Closure(): Builder}> by the name of the table */
    private function sources(Tenant $madrasa, Connection $records): array
    {
        $platform = PlatformDatabase::connection();
        $people = $this->people($madrasa, $records);
        $old = $this->rows->in($records, 'branches', $madrasa)->whereNotNull('madrasa_id')->distinct()->pluck('madrasa_id')->map(intval(...))->all();

        $sources = [
            'tenants' => [$platform, fn (): Builder => $platform->table('tenants')->where('tenants.id', $madrasa->id)],
            // The table that branches pointed at before there were tenants.
            'madrasas' => [$platform, fn (): Builder => $platform->table('madrasas')->whereIntegerInRaw('madrasas.id', $old)],
            'users' => [$platform, fn (): Builder => $platform->table('users')->whereIntegerInRaw('users.id', $people)],
        ];
        foreach (self::PLATFORM_ROWS as $table) {
            $sources[$table] = [$platform, fn (): Builder => $platform->table($table)->where("{$table}.tenant_id", $madrasa->id)];
        }
        foreach ($this->builder->tables() as $table) {
            $sources[$table] = [$records, fn (): Builder => $this->rows->in($records, $table, $madrasa)];
        }

        return $sources;
    }

    /** @return array{rows: int, sha256: string} */
    private function write(Connection $connection, Builder $rows, string $table, string $folder): array
    {
        [$total, $hash, $file] = [0, hash_init('sha256'), null];
        $this->rows->inOrder($connection, $rows, $table, 500, function (Collection $some) use ($folder, $table, $hash, &$total, &$file): void {
            // A table without rows gets no file.
            $file ??= gzopen($this->pathOf($folder, $table), 'wb6') ?: throw new RuntimeException("The rows of {$table} cannot be written.");
            foreach ($some as $row) {
                $line = self::line((array) $row);
                if (gzwrite($file, $line) !== strlen($line)) {
                    throw new RuntimeException("The rows of {$table} were not written completely. Is the disk full?");
                }
                hash_update($hash, $line);
                $total++;
            }
        });
        if ($file !== null && ! gzclose($file)) {
            throw new RuntimeException("The rows of {$table} were not written completely. Is the disk full?");
        }

        return ['rows' => $total, 'sha256' => hash_final($hash)];
    }

    /** @return list<array{disk: string, path: string, bytes: int, sha256: string}> */
    private function copyFiles(Tenant $madrasa, string $folder): array
    {
        // A person's own photo is not in the madrasa's folder.
        $photos = [];
        foreach ($this->rows($folder, 'users') as $person) {
            if (self::isPhoto($person['avatar_path']) && Storage::disk('public')->exists($person['avatar_path'])) {
                $photos[] = $person['avatar_path'];
            }
        }

        $list = [];
        foreach (['private' => [], 'public' => $photos] as $name => $also) {
            $from = Storage::disk($name);
            foreach ([...$this->files($name, $madrasa), ...$also] as $path) {
                $stream = $from->readStream($path) ?? throw new RuntimeException('A file of the madrasa cannot be read.');
                $this->disk()->writeStream("{$folder}/files/{$name}/{$path}", $stream);
                fclose($stream);
                $list[] = ['disk' => $name, 'path' => $path, 'bytes' => $from->size($path), 'sha256' => self::sum($from, $path)];
            }
        }

        return $list;
    }

    public static function isPhoto(?string $path): bool
    {
        return $path !== null && str_starts_with($path, 'avatars/');
    }

    /** @return Generator<int, string> */
    private function lines(string $folder, string $table): Generator
    {
        $path = $this->pathOf($folder, $table);
        if (! is_file($path)) {
            return;
        }
        $file = gzopen($path, 'rb') ?: throw new RuntimeException("{$folder}: the rows of {$table} cannot be read.");
        try {
            while (($line = gzgets($file)) !== false) {
                yield $line;
            }
        } finally {
            gzclose($file);
        }
    }

    /** @param array<string, mixed> $row */
    private static function line(array $row): string
    {
        ksort($row);

        return json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION)."\n";
    }

    private static function sum(FilesystemAdapter $disk, string $path): string
    {
        $stream = $disk->readStream($path) ?? throw new RuntimeException('A file cannot be read.');
        $hash = hash_init('sha256');
        hash_update_stream($hash, $stream);
        fclose($stream);

        return hash_final($hash);
    }

    private function pathOf(string $folder, string $table): string
    {
        return $this->disk()->path("{$folder}/rows/{$table}.jsonl.gz");
    }

    private function disk(): FilesystemAdapter
    {
        return Storage::disk('private');
    }
}

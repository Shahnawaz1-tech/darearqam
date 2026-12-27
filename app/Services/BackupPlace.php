<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Generator;
use RuntimeException;

/**
 * A folder with backups of the whole site. Each backup has a folder of its own, named
 * after its moment. Uploaded files hardly ever change, so each one is kept once, under
 * its checksum, and every backup has a list of the files that belong to it.
 */
final class BackupPlace
{
    /** Written last: a folder without it was cut off and is no backup. */
    private const LIST = 'backup.json';

    /** What happened to the backup afterwards: copied, tried. */
    private const NOTES = 'notes.json';

    private const FILES = 'files.jsonl.gz';

    private const FAILED = 'failed';

    private const DAMAGED = '.damaged';

    private const NAME = '/^\d{8}-\d{6}$/';

    public function __construct(private readonly string $root) {}

    /** @return list<string> Finished backups, the newest first. */
    public function names(): array
    {
        return array_values(array_filter($this->folders(), fn (string $name): bool => is_file($this->pathOf($name, self::LIST))));
    }

    public function pathOf(string $name, string $file = ''): string
    {
        if (preg_match(self::NAME, $name) !== 1) {
            throw new RuntimeException("“{$name}” is not the name of a backup.");
        }

        return "{$this->root}/{$name}".($file === '' ? '' : "/{$file}");
    }

    /** A file of the place itself, beside the backups. Nobody else can read this folder. */
    public function pathOfOwn(string $file): string
    {
        if (! is_dir($this->root)) {
            mkdir($this->root, 0700, true);
        }

        return "{$this->root}/{$file}";
    }

    /**
     * Held until it is closed, or until the program ends, however that happens.
     *
     * @return resource|null null when somebody else has it
     */
    public function lock()
    {
        $file = fopen($this->pathOfOwn('lock'), 'c') ?: throw new RuntimeException('The folder for backups cannot be written.');
        if (flock($file, LOCK_EX | LOCK_NB)) {
            return $file;
        }
        fclose($file);

        return null;
    }

    /** Only looks: a page must not make folders, nor fail where it may not read. */
    public function busy(): bool
    {
        $file = @fopen("{$this->root}/lock", 'r');
        if ($file === false) {
            return false;
        }
        $free = flock($file, LOCK_SH | LOCK_NB);
        fclose($file);

        return ! $free;
    }

    /** Where a file with this checksum is kept. */
    public function pathOfFile(string $sum): string
    {
        return "{$this->root}/files/".substr($sum, 0, 2)."/{$sum}";
    }

    public function begin(string $name): void
    {
        if (is_dir($this->pathOf($name)) || ! mkdir($this->pathOf($name), 0700, true)) {
            throw new RuntimeException("The folder {$name} for the backup could not be made.");
        }
    }

    /**
     * @param  array{databases: list<array{name: string, main: bool, file: string, bytes: int, sha256: string, tables: int, content: string}>, files: array{count: int, bytes: int, sha256: string}}  $list
     */
    public function finish(string $name, array $list): void
    {
        $this->put($this->pathOf($name, self::LIST), ['version' => 1, 'made_at' => now()->toIso8601String(), ...$list]);
    }

    /**
     * @return array{version: int, made_at: string, databases: list<array{name: string, main: bool, file: string, bytes: int, sha256: string, tables: int, content: string}>, files: array{count: int, bytes: int, sha256: string}}
     */
    public function contents(string $name): array
    {
        $text = is_file($path = $this->pathOf($name, self::LIST)) ? file_get_contents($path) : false;

        return json_decode($text === false ? throw new RuntimeException("There is no backup {$name}.") : $text, true, flags: JSON_THROW_ON_ERROR);
    }

    public function madeAt(string $name): CarbonImmutable
    {
        return CarbonImmutable::parse($this->contents($name)['made_at']);
    }

    /** The last try to make a backup did not work. Null: it did. */
    public function failedAt(): ?CarbonImmutable
    {
        $path = "{$this->root}/".self::FAILED;

        return is_file($path) ? CarbonImmutable::createFromTimestamp((int) filemtime($path)) : null;
    }

    public function failed(bool $failed): void
    {
        $path = $this->pathOfOwn(self::FAILED);
        if ($failed) {
            @touch($path, now()->getTimestamp());
        } elseif (is_file($path)) {
            unlink($path);
        }
    }

    /** @return array<string, mixed> */
    public function notes(string $name): array
    {
        $path = $this->pathOf($name, self::NOTES);

        return is_file($path) ? (array) json_decode((string) file_get_contents($path), true) : [];
    }

    /** @param array<string, mixed> $notes */
    public function note(string $name, array $notes): void
    {
        $this->put($this->pathOf($name, self::NOTES), [...$this->notes($name), ...$notes]);
    }

    /**
     * Writes the list of a backup's files, and gives its totals.
     *
     * @param  iterable<array{disk: string, path: string, bytes: int, changed: int, sha256: string}>  $files
     * @return array{count: int, bytes: int, sha256: string}
     */
    public function listFiles(string $name, iterable $files): array
    {
        [$count, $bytes] = [0, 0];
        $out = gzopen($this->pathOf($name, self::FILES), 'wb6') ?: throw new RuntimeException('The list of files cannot be written.');
        foreach ($files as $file) {
            $line = json_encode($file, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n";
            if (gzwrite($out, $line) !== strlen($line)) {
                throw new RuntimeException('The list of files was not written completely. Is the disk full?');
            }
            $count++;
            $bytes += $file['bytes'];
        }
        if (! gzclose($out)) {
            throw new RuntimeException('The list of files was not written completely. Is the disk full?');
        }

        return ['count' => $count, 'bytes' => $bytes, 'sha256' => self::sum($this->pathOf($name, self::FILES))];
    }

    /**
     * A damaged list is refused at once. Read to where it breaks off, it would look shorter,
     * and files that are still needed would be taken for old ones.
     *
     * @return Generator<int, array{disk: string, path: string, bytes: int, changed: int, sha256: string}>
     */
    public function files(string $name): Generator
    {
        if (! is_file($path = $this->pathOf($name, self::FILES)) || self::sum($path) !== $this->contents($name)['files']['sha256']) {
            throw new RuntimeException("{$name}: the list of files is missing or damaged.");
        }
        $in = gzopen($path, 'rb') ?: throw new RuntimeException("The list of files of {$name} cannot be read.");
        try {
            while (($line = gzgets($in)) !== false) {
                yield json_decode($line, true, flags: JSON_THROW_ON_ERROR);
            }
        } finally {
            gzclose($in);
        }
    }

    /**
     * Keeps a file, once. The checksum is of what was written, so a file that changes
     * meanwhile cannot make the backup wrong.
     *
     * @return array{bytes: int, sha256: string}|null null when the file is gone
     */
    public function keep(string $path): ?array
    {
        $in = @fopen($path, 'rb');
        if ($in === false) {
            clearstatcache(true, $path);

            return file_exists($path) ? throw new RuntimeException('A file of the site cannot be read. Look at the rights of storage/app.') : null;
        }
        if (! is_dir("{$this->root}/files")) {
            mkdir("{$this->root}/files", 0700, true);
        }
        $part = tempnam("{$this->root}/files", 'new') ?: throw new RuntimeException('The folder for backups cannot be written.');
        [$hash, $bytes, $out] = [hash_init('sha256'), 0, fopen($part, 'wb')];

        try {
            while ($out !== false && ! feof($in)) {
                $some = (string) fread($in, 1 << 20);
                if (fwrite($out, $some) !== strlen($some)) {
                    throw new RuntimeException('A file was not copied completely. Is the disk full?');
                }
                hash_update($hash, $some);
                $bytes += strlen($some);
            }
            if ($out === false || ! fclose($out)) {
                throw new RuntimeException('A file was not copied completely. Is the disk full?');
            }
            $out = false;
            $this->settle($part, $sum = hash_final($hash));
        } finally {
            fclose($in);
            if (is_resource($out)) {
                fclose($out);
            }
            if (is_file($part)) {
                unlink($part);
            }
        }

        return ['bytes' => $bytes, 'sha256' => $sum];
    }

    public function has(string $sum, int $bytes): bool
    {
        return is_file($path = $this->pathOfFile($sum)) && filesize($path) === $bytes;
    }

    /** Reads everything that belongs to a backup, and fails when anything is not as its lists say. */
    public function verify(string $name): void
    {
        $list = $this->contents($name);
        foreach ($list['databases'] as $database) {
            if (! is_file($path = $this->pathOf($name, $database['file'])) || self::sum($path) !== $database['sha256']) {
                throw new RuntimeException("{$name}: the copy of the database {$database['name']} is missing or damaged.");
            }
        }
        $seen = [];
        foreach ($this->files($name) as $file) {
            if (isset($seen[$file['sha256']])) {
                continue;
            }
            if (! is_file($path = $this->pathOfFile($file['sha256'])) || self::sum($path) !== $file['sha256']) {
                // Put aside, so that the next backup copies the file anew.
                @rename($path, $path.self::DAMAGED);

                throw new RuntimeException("{$name}: a file is missing or damaged.");
            }
            $seen[$file['sha256']] = true;
        }
    }

    /** Copies one backup to another place, only what is not there yet, and reads the copy of it. */
    public function copyTo(self $other, string $name): void
    {
        foreach ($this->files($name) as $file) {
            if (! $other->has($file['sha256'], $file['bytes'])
                && ($other->keep($this->pathOfFile($file['sha256']))['sha256'] ?? null) !== $file['sha256']) {
                throw new RuntimeException("{$name}: a file could not be copied to the second place.");
            }
        }
        if (! is_dir($other->pathOf($name))) {
            $other->begin($name);
        }
        $list = $this->contents($name);
        $parts = [...array_column($list['databases'], 'sha256', 'file'), self::FILES => $list['files']['sha256']];
        foreach ($parts as $file => $sum) {
            if (! copy($this->pathOf($name, $file), $other->pathOf($name, $file)) || self::sum($other->pathOf($name, $file)) !== $sum) {
                throw new RuntimeException("{$name}: the copy at the second place is not the same.");
            }
        }
        $other->put($other->pathOf($name, self::LIST), $list);
    }

    /**
     * Removes what is no longer needed: old backups, folders of work that was cut off,
     * and files that no backup names any more. Never the newest backup.
     *
     * @return int how many backups were removed
     */
    public function tidy(int $days, int $weeks): int
    {
        $names = $this->names();
        $keep = array_slice($names, 0, 1);
        $firsts = [];
        foreach ($names as $name) {
            $made = $this->dayOf($name);
            if ($made->gte(now()->subDays($days))) {
                $keep[] = $name;
            } elseif ($made->gte(now()->subWeeks($weeks))) {
                // Newest first, so the first one of the week is what stays.
                $firsts[$made->format('o-W')] = $name;
            }
        }
        $old = array_diff($names, $keep, $firsts);
        // A folder that has no list yet can be work that is going on.
        $cut = array_filter(array_diff($this->folders(), $names), fn (string $name): bool => $this->dayOf($name)->lt(now()->subDay()));
        foreach ([...$old, ...$cut] as $name) {
            $this->remove($name);
        }

        $this->removeUnnamed(array_diff($names, $old));

        return count($old);
    }

    /** @param array<string> $names */
    private function removeUnnamed(array $names): void
    {
        $needed = [];
        foreach ($names as $name) {
            foreach ($this->files($name) as $file) {
                $needed[$file['sha256']] = true;
            }
        }
        foreach (glob("{$this->root}/files/*/*") ?: [] as $path) {
            if (preg_match('/^[0-9a-f]{64}$/', $sum = basename($path, self::DAMAGED)) === 1 && ! isset($needed[$sum])) {
                unlink($path);
            }
        }
        foreach (glob("{$this->root}/files/new*") ?: [] as $path) {
            if (is_file($path) && filemtime($path) < time() - 86400) {
                unlink($path);
            }
        }
    }

    public function remove(string $name): void
    {
        $folder = $this->pathOf($name);
        // Without its list it is no backup any more, should this be cut off.
        if (is_file("{$folder}/".self::LIST)) {
            unlink("{$folder}/".self::LIST);
        }
        foreach (array_diff(scandir($folder) ?: [], ['.', '..']) as $file) {
            unlink("{$folder}/{$file}");
        }
        rmdir($folder);
    }

    /** @return list<string> */
    private function folders(): array
    {
        $names = is_dir($this->root) ? array_filter(@scandir($this->root, SCANDIR_SORT_DESCENDING) ?: [],
            fn (string $name): bool => preg_match(self::NAME, $name) === 1 && is_dir("{$this->root}/{$name}")) : [];

        return array_values($names);
    }

    private function dayOf(string $name): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Ymd-His', $name, (string) config('app.timezone')) ?? throw new RuntimeException("“{$name}” is not the name of a backup.");
    }

    private function settle(string $part, string $sum): void
    {
        $path = $this->pathOfFile($sum);
        if (is_file($path) && self::sum($path) === $sum) {
            return;
        }
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0700, true);
        }
        if (! rename($part, $path)) {
            throw new RuntimeException('A file of the backup could not be saved.');
        }
    }

    /** @param array<string, mixed> $list */
    private function put(string $path, array $list): void
    {
        $text = json_encode($list, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (file_put_contents("{$path}.part", $text) !== strlen($text) || ! rename("{$path}.part", $path)) {
            throw new RuntimeException('The list of the backup was not written completely. Is the disk full?');
        }
    }

    public static function sum(string $path): string
    {
        return hash_file('sha256', $path) ?: throw new RuntimeException('A file of the backup cannot be read.');
    }
}

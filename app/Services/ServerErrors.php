<?php

namespace App\Services;

use Symfony\Component\Console\Exception\ExceptionInterface as MistypedCommand;
use Throwable;

/**
 * Which errors the software had lately, one small file for each kind. Only what went wrong
 * and where in the program, never the message: that can hold a person's data.
 */
class ServerErrors
{
    public const DAYS = 7;

    /** More kinds than this in a week are not worth a file each. */
    private const MOST = 100;

    /** Called for every error that goes into the log. It must not cause another one. */
    public function note(Throwable $error): void
    {
        if (config('watch.folder') === null || $error instanceof MistypedCommand) {
            return;
        }

        try {
            $kind = ['what' => class_basename($error), 'place' => $this->place($error)];
            $path = $this->folder().'/'.sha1(implode('|', $kind)).'.json';
            if (! is_file($path) && count($this->paths()) >= self::MOST) {
                return;
            }
            $file = fopen($path, 'c+');
            if ($file === false) {
                return;
            }
            flock($file, LOCK_EX);
            $before = json_decode((string) stream_get_contents($file), true) ?: ['count' => 0, 'first' => now()->getTimestamp()];
            // The pattern of the address, such as students/{student}: no number of a person.
            $page = request()->route()?->uri();
            rewind($file);
            ftruncate($file, 0);
            fwrite($file, (string) json_encode([...$kind, 'page' => $page ?? $before['page'] ?? null, 'count' => $before['count'] + 1, 'first' => $before['first'], 'last' => now()->getTimestamp()]));
            fclose($file);
        } catch (Throwable) {
            // The error itself is in the log.
        }
    }

    /** @return list<array{what: string, place: string, page: string|null, count: int, first: int, last: int}> The latest first. */
    public function lately(): array
    {
        $found = [];
        foreach ($this->paths() as $path) {
            $kind = json_decode((string) @file_get_contents($path), true);
            if (isset($kind['last']) && $kind['last'] >= now()->subDays(self::DAYS)->getTimestamp()) {
                $found[] = $kind;
            }
        }
        usort($found, fn (array $a, array $b): int => $b['last'] <=> $a['last']);

        return $found;
    }

    public function tidy(): void
    {
        foreach ($this->paths() as $path) {
            if (filemtime($path) < now()->subDays(self::DAYS)->getTimestamp()) {
                unlink($path);
            }
        }
    }

    /** The first line of our own program that led to it. */
    private function place(Throwable $error): string
    {
        $lines = [['file' => $error->getFile(), 'line' => $error->getLine()], ...$error->getTrace()];
        $own = array_filter($lines, fn (array $line): bool => str_starts_with($this->short($line['file'] ?? ''), 'app/'));
        $line = reset($own) ?: $lines[0];

        return $this->short($line['file'] ?? '').':'.($line['line'] ?? 0);
    }

    private function short(string $file): string
    {
        [$file, $root] = [str_replace('\\', '/', $file), str_replace('\\', '/', base_path()).'/'];

        return str_starts_with($file, $root) ? substr($file, strlen($root)) : basename($file);
    }

    /** @return list<string> */
    private function paths(): array
    {
        // Only looks. A folder made by a command that root ran could not be written by the website.
        return config('watch.folder') === null ? [] : (glob(config('watch.folder').'/errors/*.json') ?: []);
    }

    private function folder(): string
    {
        $folder = config('watch.folder').'/errors';
        if (! is_dir($folder)) {
            @mkdir($folder, 0700, true);
        }

        return $folder;
    }
}

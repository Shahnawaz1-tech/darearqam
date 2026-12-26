<?php

namespace App\Services;

use Closure;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Pdo\Mysql;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Writes a whole database into one compressed file and brings it back. MySQL's own
 * programs do the work, so the file can also be used without this software. SQLite is
 * for trying things out.
 */
class DatabaseCopy
{
    /** One moment for all tables, while people go on working. "loose": MariaDB does not know these two. */
    private const DUMP = ['--single-transaction', '--quick', '--skip-lock-tables', '--no-tablespaces', '--order-by-primary', '--hex-blob',
        '--skip-dump-date', '--default-character-set=utf8mb4', '--loose-set-gtid-purged=OFF', '--loose-column-statistics=0'];

    private const SECONDS = 3 * 3600;

    /** The ending of the file, which also says how to read it. */
    public function ending(Connection $connection): string
    {
        return $this->isSqlite($connection) ? 'sqlite.gz' : 'sql.gz';
    }

    /** A copy of the same SQLite file differs only in counters at its beginning. */
    private const SQLITE_HEAD = 100;

    /** @return array{tables: int, content: string} what is in the file, read back from it */
    public function write(Connection $from, string $file): array
    {
        if ($this->isSqlite($from)) {
            $this->writeSqlite($from, $file);

            return [...$this->content($file), 'tables' => count($from->getSchemaBuilder()->getTableListing())];
        } else {
            $out = gzopen($file, 'wb6') ?: throw new RuntimeException('The backup of the database cannot be written.');
            try {
                $this->run('mysqldump', $from, self::DUMP, function (string $some) use ($out): void {
                    if (gzwrite($out, $some) !== strlen($some)) {
                        throw new RuntimeException('The backup of the database was not written completely. Is the disk full?');
                    }
                });
            } finally {
                $closed = gzclose($out);
            }
            if (! $closed) {
                throw new RuntimeException('The backup of the database was not written completely. Is the disk full?');
            }
        }

        return $this->content($file);
    }

    /**
     * Reads the whole file. The same database gives the same content, wherever it stands.
     *
     * @return array{tables: int, content: string}
     */
    public function content(string $file): array
    {
        $in = is_file($file) ? gzopen($file, 'rb') : false;
        if ($in === false) {
            throw new RuntimeException('The backup of the database cannot be read.');
        }
        [$hash, $tables, $last, $starts] = [hash_init('sha256'), 0, '', true];
        $sql = str_ends_with($file, '.sql.gz');
        if (! $sql) {
            gzread($in, self::SQLITE_HEAD);
        }

        while (! gzeof($in)) {
            $some = $sql ? gzgets($in, 1 << 20) : gzread($in, 1 << 20);
            if ($some === false) {
                break;
            }
            // Remarks name the server and its version. A value never begins a line.
            if ($sql && $starts && str_starts_with($some, '--')) {
                $last = trim($some) === '--' ? $last : $some;
            } else {
                // After loading, MySQL also names the character set of a column, which its collation already tells.
                hash_update($hash, $sql && $starts && str_starts_with($some, '  `') ? (string) preg_replace('/ CHARACTER SET \w+(?= COLLATE )/', '', $some) : $some);
                $last = trim($some) === '' ? $last : '';
                $tables += (int) ($sql && $starts && str_starts_with($some, 'CREATE TABLE '));
            }
            $starts = str_ends_with($some, "\n");
        }
        gzclose($in);

        if ($sql && ! str_starts_with($last, '-- Dump completed')) {
            throw new RuntimeException('The backup of the database has no end, so a part of it is missing.');
        }

        return ['tables' => $tables, 'content' => hash_final($hash)];
    }

    /** Only into a database without tables. */
    public function read(string $file, Connection $into): void
    {
        if (! $this->isEmpty($into)) {
            throw new RuntimeException("The database {$into->getDatabaseName()} is not empty, so nothing was put into it.");
        }
        if ($this->isSqlite($into)) {
            $into->disconnect();
            $in = gzopen($file, 'rb') ?: throw new RuntimeException('The backup of the database cannot be read.');
            $done = file_put_contents($into->getDatabaseName(), $in);
            gzclose($in);
            $into->reconnect();
            if ($done === false) {
                throw new RuntimeException('The database could not be written.');
            }

            return;
        }

        $in = fopen('compress.zlib://'.$file, 'rb') ?: throw new RuntimeException('The backup of the database cannot be read.');
        try {
            $this->run('mysql', $into, ['--default-character-set=utf8mb4', '--binary-mode'], null, $in);
        } finally {
            fclose($in);
        }
    }

    public function isEmpty(Connection $connection): bool
    {
        // MySQL lists the tables of every database the account can see.
        return $connection->getSchemaBuilder()->getTableListing($this->isSqlite($connection) ? null : $connection->getDatabaseName()) === [];
    }

    /** Removes every table. Whoever calls this has made sure that nobody needs them. */
    public function clear(Connection $connection): void
    {
        $connection->getSchemaBuilder()->dropAllTables();
    }

    /** A connection to another database on the same server, with the same account. */
    public function beside(Connection $main, string $database, string $name): Connection
    {
        if (preg_match('/^[A-Za-z0-9_]{1,64}$/', $database) !== 1) {
            throw new RuntimeException("“{$database}” cannot be the name of a database. Use only letters, digits and _.");
        }
        if ($this->isSqlite($main)) {
            if ($main->getDatabaseName() === ':memory:') {
                throw new RuntimeException('A database in the memory has no place beside it.');
            }
            $database = dirname($main->getDatabaseName())."/{$database}.sqlite";
            if (! file_exists($database)) {
                touch($database);
            }
        }
        DB::purge($name);
        config(["database.connections.{$name}" => [...$main->getConfig(), 'name' => $name, 'database' => $database]]);

        return DB::connection($name);
    }

    private function writeSqlite(Connection $from, string $file): void
    {
        $plain = "{$file}.part";
        $from->statement('VACUUM INTO ?', [$plain]);
        $in = fopen($plain, 'rb');
        $out = gzopen($file, 'wb6');
        $done = $in !== false && $out !== false && stream_copy_to_stream($in, $out) === filesize($plain);
        if ($in !== false) {
            fclose($in);
        }
        $done = $out !== false && gzclose($out) && $done;
        unlink($plain);
        if (! $done) {
            throw new RuntimeException('The backup of the database was not written completely. Is the disk full?');
        }
    }

    /**
     * @param  list<string>  $options
     * @param  (Closure(string): void)|null  $take  Gets what the program writes.
     * @param  resource|null  $give  What the program reads.
     */
    private function run(string $program, Connection $connection, array $options, ?Closure $take = null, $give = null): void
    {
        $settings = $this->settings($connection);
        $trouble = '';

        try {
            $process = new Process([$this->find($program, $connection), "--defaults-extra-file={$settings}", ...$options, $connection->getDatabaseName()]);
            // Nothing is kept in memory: a database can be larger than that.
            $process->setTimeout(self::SECONDS)->disableOutput();
            if ($give !== null) {
                $process->setInput($give);
            }
            $code = $process->run(function (string $type, string $some) use ($take, &$trouble): void {
                if ($type === Process::ERR) {
                    $trouble = substr($trouble.$some, 0, 2000);
                } elseif ($take !== null) {
                    $take($some);
                }
            });
        } finally {
            unlink($settings);
        }

        if ($code !== 0) {
            // What "mysql" says can hold a value of a record, so only the number of the error is taken from it.
            $why = $program === 'mysql' ? implode(', ', preg_match_all('/ERROR \d+ \(\w+\)(?: at line \d+)?/', $trouble, $found) > 0 ? $found[0] : ['no reason given']) : trim($trouble);

            throw new DatabaseCopyFailed("{$program} stopped with {$code}: {$why}");
        }
    }

    /** The account in a file that only this user can read. On the command line everybody would see it. */
    private function settings(Connection $connection): string
    {
        $of = fn (string $key): mixed => $connection->getConfig($key);
        $socket = $of('unix_socket');
        $authority = ((array) $of('options'))[Mysql::ATTR_SSL_CA] ?? null;
        $lines = array_filter([
            'host' => $socket ? null : (is_array($of('host')) ? ($of('host')[0] ?? null) : $of('host')),
            'port' => $socket ? null : $of('port'),
            'socket' => $socket ?: null,
            'user' => $of('username'),
            'password' => $of('password'),
            'ssl-ca' => $authority,
        ], fn (mixed $value): bool => $value !== null && $value !== '');

        $file = tempnam(storage_path('framework'), 'sql') ?: throw new RuntimeException('The folder storage/framework cannot be written.');
        chmod($file, 0600);
        $text = "[client]\n";
        foreach ($lines as $key => $value) {
            $text .= $key.'="'.addcslashes((string) $value, '"\\')."\"\n";
        }
        file_put_contents($file, $text);

        return $file;
    }

    private function find(string $program, Connection $connection): string
    {
        $folders = array_filter([config('backup.tools')]);
        // Where MySQL itself is installed, in case it runs on this computer.
        $folders[] = rtrim((string) $connection->scalar('select @@basedir'), '/\\').DIRECTORY_SEPARATOR.'bin';
        $finder = new ExecutableFinder;

        foreach ([$program, $program === 'mysql' ? 'mariadb' : 'mariadb-dump'] as $name) {
            foreach ($folders as $folder) {
                foreach (['', '.exe'] as $ending) {
                    if (is_file($path = $folder.DIRECTORY_SEPARATOR.$name.$ending)) {
                        return $path;
                    }
                }
            }
            if (($path = $finder->find($name)) !== null) {
                return $path;
            }
        }

        throw new RuntimeException("The program {$program} was not found. Install the client of MySQL, or write its folder in BACKUP_MYSQL_FOLDER.");
    }

    private function isSqlite(Connection $connection): bool
    {
        return $connection->getDriverName() === 'sqlite';
    }
}

<?php

namespace App\Services;

use App\Models\Tenant;
use App\Tenancy\MadrasaDatabases;
use App\Tenancy\PlatformDatabase;
use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Blueprint;
use RuntimeException;

/**
 * Makes the database of one madrasa. Its tables are copied from the shared
 * database, so they always have today's structure. Three small tables come with
 * them, so that the links between tables stay real: one row for the madrasa, the
 * list of its people, and the old madrasas table that branches still point at.
 */
class MadrasaDatabaseBuilder
{
    /** Tables that never leave the platform's database. Every other table belongs to a madrasa. */
    public const PLATFORM_TABLES = [
        'users', 'tenants', 'tenant_user', 'tenant_invitations', 'tenant_domains', 'user_approval_logs',
        'plans', 'subscriptions', 'plan_payments', 'plan_invoices', 'plan_refunds', 'platform_accounts',
        'payment_gateways', 'plan_checkouts',
        'platform_audit_logs', 'demo_requests', 'site_settings', 'madrasa_codes', 'madrasas',
        'notifications', 'sessions', 'password_reset_tokens', 'cache', 'cache_locks',
        'jobs', 'job_batches', 'failed_jobs', 'migrations',
    ];

    public function __construct(private readonly MadrasaDatabases $databases) {}

    /** @return list<string> */
    public function tables(): array
    {
        $tables = array_diff($this->tablesOf(PlatformDatabase::connection()), self::PLATFORM_TABLES);
        sort($tables);

        return $tables;
    }

    /** @return list<string> */
    public function tablesOf(Connection $connection): array
    {
        // MySQL lists the tables of every database the account can see.
        $schema = $connection->getDriverName() === 'sqlite' ? null : $connection->getDatabaseName();

        return $connection->getSchemaBuilder()->getTableListing($schema, schemaQualified: false);
    }

    public function nameFor(Tenant $madrasa): string
    {
        $platform = (string) PlatformDatabase::connection()->getDatabaseName();
        $base = $platform === ':memory:' ? 'madrasa' : pathinfo($platform, PATHINFO_FILENAME);
        $name = $base.sprintf('_t%06d', $madrasa->id);

        // It becomes part of a statement in which nothing can be quoted by the driver.
        return preg_match('/^[A-Za-z0-9_]{1,64}$/', $name) === 1
            ? $name
            : throw new RuntimeException("“{$name}” cannot be the name of a database. Use only letters, digits and _ in the name of the platform's database.");
    }

    /** An empty database with all tables. Fails when it already holds tables. */
    public function build(Tenant $madrasa, string $name): Connection
    {
        $this->make($name);
        $own = $this->databases->open($madrasa, $name);

        if ($this->tablesOf($own) !== []) {
            throw new RuntimeException("The database {$name} already has tables in it, so nothing was changed.");
        }

        $platform = PlatformDatabase::connection();
        $own->getSchemaBuilder()->withoutForeignKeyConstraints(function () use ($own, $platform): void {
            $this->anchors($own);
            foreach (['madrasas', 'migrations', ...$this->tables()] as $table) {
                foreach ($this->structure($platform, $table) as $statement) {
                    $own->getPdo()->exec($statement);
                }
            }
        });

        // So that madrasa:migrate knows what this structure already contains.
        $folder = array_map(fn (string $file): string => basename($file, '.php'), glob(database_path('migrations/madrasa/*.php')) ?: []);
        $own->table('migrations')->insert($platform->table('migrations')->whereIn('migration', $folder)->get(['migration', 'batch'])
            ->map(fn (object $row): array => (array) $row)->all());
        $own->table('tenants')->insert(['id' => $madrasa->id, 'name' => $madrasa->name]);

        return $own;
    }

    /** Empties a database that an earlier try left behind. Never one that is in use. */
    public function clear(Tenant $madrasa, string $name): void
    {
        if ($madrasa->refresh()->getAttribute('database_state') === MadrasaDatabases::OWN || $name !== $this->nameFor($madrasa)) {
            throw new RuntimeException('This database is in use, so it is not emptied.');
        }

        $this->make($name);
        $own = $this->databases->open($madrasa, $name);
        $own->getSchemaBuilder()->withoutForeignKeyConstraints(function () use ($own): void {
            foreach ($this->tablesOf($own) as $table) {
                $own->getSchemaBuilder()->drop($table);
            }
        });
    }

    /**
     * Removes the database of a madrasa that is being erased, with everything in it.
     *
     * @return bool whether there was one
     */
    public function drop(Tenant $madrasa): bool
    {
        $place = $madrasa->refresh()->getAttributes();
        // The platform's database can have got another name since.
        $name = $place['database_name'] ?? $this->nameFor($madrasa);
        $platform = PlatformDatabase::connection();
        if ($madrasa->status !== Tenant::STATUS_ERASING || $name === $platform->getDatabaseName()
            || preg_match('/^[A-Za-z0-9_]{1,56}'.sprintf('_t%06d', $madrasa->id).'$/', $name) !== 1) {
            throw new RuntimeException("The database {$name} is not removed, because it may belong to something else.");
        }
        if (! $this->exists($name, $madrasa)) {
            return false;
        }

        $own = $this->databases->open($madrasa, $name);
        if (in_array('tenants', $this->tablesOf($own), true) && $own->table('tenants')->where('id', '!=', $madrasa->id)->exists()) {
            throw new RuntimeException("The database {$name} is not removed, because it says that it belongs to another madrasa.");
        }
        unset($own);
        $this->databases->forget($madrasa);

        if ($platform->getDriverName() !== 'sqlite') {
            $platform->getPdo()->exec("DROP DATABASE `{$name}`");
        } elseif ($platform->getDatabaseName() !== ':memory:' && ! unlink($this->fileOf($name))) {
            throw new RuntimeException("The database {$name} could not be removed.");
        }

        return true;
    }

    private function exists(string $name, Tenant $madrasa): bool
    {
        $platform = PlatformDatabase::connection();

        return match (true) {
            $platform->getDriverName() !== 'sqlite' => $platform->table('information_schema.schemata')->where('schema_name', $name)->exists(),
            // It lives only as long as its connection.
            $platform->getDatabaseName() === ':memory:' => $madrasa->hasOwnDatabase(),
            default => file_exists($this->fileOf($name)),
        };
    }

    private function fileOf(string $name): string
    {
        return dirname(PlatformDatabase::connection()->getDatabaseName())."/{$name}.sqlite";
    }

    /**
     * How the tables of a madrasa's database differ from the shared ones.
     *
     * @return list<string>
     */
    public function differences(Connection $own): array
    {
        $platform = PlatformDatabase::connection();
        $found = [];
        [$expected, $there] = [$this->tables(), array_diff($this->tablesOf($own), self::PLATFORM_TABLES)];

        foreach (array_diff($expected, $there) as $table) {
            $found[] = "{$table}: missing";
        }
        foreach (array_diff($there, $expected) as $table) {
            $found[] = "{$table}: not in the shared database";
        }
        foreach (array_intersect($expected, $there) as $table) {
            if ($this->structure($platform, $table) !== $this->structure($own, $table)) {
                $found[] = "{$table}: other structure";
            }
        }

        return $found;
    }

    private function make(string $name): void
    {
        $platform = PlatformDatabase::connection();
        if ($platform->getDriverName() !== 'sqlite') {
            // The website's account needs rights on this name; see docs/SEPARATE_DATABASES.md.
            $platform->getPdo()->exec("CREATE DATABASE IF NOT EXISTS `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

            return;
        }

        if ($platform->getDatabaseName() !== ':memory:' && ! file_exists($this->fileOf($name))) {
            touch($this->fileOf($name));
        }
    }

    private function anchors(Connection $own): void
    {
        $own->getSchemaBuilder()->create('tenants', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });
        // See MadrasaPeople.
        $own->getSchemaBuilder()->create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->index();
            $table->string('phone', 32)->nullable();
            $table->string('avatar_path')->nullable();
            $table->timestamps();
        });
    }

    /**
     * The statements that make a table, without the number its next row gets.
     *
     * @return list<string>
     */
    private function structure(Connection $connection, string $table): array
    {
        if ($connection->getDriverName() === 'sqlite') {
            return array_values($connection->table('sqlite_master')->where('tbl_name', $table)->whereIn('type', ['table', 'index'])
                ->whereNotNull('sql')->orderByDesc('type')->orderBy('name')->pluck('sql')->map(strval(...))->all());
        }

        $made = (array) $connection->selectOne("SHOW CREATE TABLE `{$table}`");

        return [(string) preg_replace('/ AUTO_INCREMENT=\d+/', '', (string) $made['Create Table'])];
    }
}

<?php

namespace App\Tenancy;

use App\Models\Tenant;
use Illuminate\Database\Connection;
use Illuminate\Database\Events\ConnectionEvent;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\ConfigurationUrlParser;
use Illuminate\Support\Facades\DB;

/**
 * Where the records of a madrasa are: in the database all madrasas share, or in
 * one of its own. Only TenantContext switches between them, so a page, a job and
 * a visitor's link all find a madrasa's records in the same way.
 *
 * While a madrasa with a database of its own is active, that database is the
 * default connection. Accounts, plans and everything else of the platform stay
 * where they are: see PlatformDatabase and the OnPlatform trait.
 */
class MadrasaDatabases
{
    /** tenants.database_state. Null: the shared database. */
    public const OWN = 'own';

    public const PREPARING = 'preparing';

    public const FAILED = 'failed';

    /** The connection of the active madrasa. Null while the shared database is used. */
    private ?string $active = null;

    /** The default connection from before the switch. */
    private ?string $platform = null;

    /** @var array<string, int> For each madrasa connection with an open transaction: how deep the platform's was before. */
    private array $paired = [];

    public static function enabled(): bool
    {
        return (bool) config('tenancy.own_databases');
    }

    public function platformName(): string
    {
        return $this->platform ?? (string) config('database.default');
    }

    /** Whether the active madrasa's records are in another database than the accounts. */
    public function split(): bool
    {
        return $this->active !== null;
    }

    /** Called by TenantContext only. */
    public function use(?Tenant $madrasa): void
    {
        $name = $madrasa === null ? null : $this->connectionOf($madrasa);
        $this->settle();

        if ($name === $this->active) {
            return;
        }

        $left = $this->active;
        $this->platform ??= (string) config('database.default');
        DB::setDefaultConnection($name ?? $this->platform);
        $this->active = $name;
        if ($name === null) {
            $this->platform = null;
        }

        // A worker goes through many madrasas and must not keep them all open.
        if ($left !== null && app()->runningInConsole() && config("database.connections.{$left}.database") !== ':memory:'
            && DB::connection($left)->transactionLevel() === 0) {
            DB::purge($left);
        }
    }

    /** The connection to a madrasa's own database, without making the madrasa active. */
    public function connection(Tenant $madrasa): ?Connection
    {
        $name = $this->connectionOf($madrasa);

        return $name === null ? null : DB::connection($name);
    }

    /** For creating and filling a database that is not in use yet. */
    public function open(Tenant $madrasa, string $database): Connection
    {
        $name = $this->nameFor($madrasa);
        $this->register($name, $database);

        return DB::connection($name);
    }

    /** Closes the connection to a madrasa's own database, which is about to be removed. */
    public function forget(Tenant $madrasa): void
    {
        $name = $this->nameFor($madrasa);
        DB::purge($name);
        config(["database.connections.{$name}" => null]);
    }

    /**
     * What one database is asked about rows in the other: the query itself while
     * both are one database, otherwise the values it finds.
     *
     * @param  Builder|\Illuminate\Database\Eloquent\Builder<covariant \Illuminate\Database\Eloquent\Model>  $query
     */
    public function values(mixed $query, string $column): mixed
    {
        return $this->split() ? $query->pluck($column)->all() : $query->select($column);
    }

    /**
     * A transaction on a madrasa's own database covers the platform's database
     * too, as it did while they were one. Locks on a madrasa or an account then
     * hold until the end, and an error undoes both.
     *
     * The madrasa's side is saved first. Between the two there is a moment in
     * which a lost connection leaves only that side saved; madrasa:check finds it.
     */
    public function follow(ConnectionEvent $event): void
    {
        $own = $event->connection;
        $name = (string) $own->getName();
        if (! str_starts_with($name, 'madrasa_')) {
            return;
        }
        $platform = PlatformDatabase::connection();

        if ($event instanceof TransactionBeginning) {
            if ($own->transactionLevel() === 1) {
                $this->undo($name);
                $this->paired[$name] = $platform->transactionLevel();
            }
            if (isset($this->paired[$name])) {
                $platform->beginTransaction();
            }

            return;
        }
        if (! isset($this->paired[$name])) {
            return;
        }

        $depth = $this->paired[$name] + $own->transactionLevel();
        if ($own->transactionLevel() === 0) {
            unset($this->paired[$name]);
        }
        if ($event instanceof TransactionCommitted) {
            while ($platform->transactionLevel() > $depth) {
                $platform->commit();
            }
        } else {
            $platform->rollBack($depth);
        }
    }

    protected function register(string $name, string $database): void
    {
        $platform = (new ConfigurationUrlParser)->parseConfiguration((array) config("database.connections.{$this->platformName()}"));
        if (($platform['driver'] ?? null) === 'sqlite') {
            $file = (string) $platform['database'];
            $database = $file === ':memory:' ? $file : dirname($file)."/{$database}.sqlite";
        }
        if (config("database.connections.{$name}.database") === $database) {
            return;
        }

        config(["database.connections.{$name}" => [...$platform, 'database' => $database]]);
        DB::purge($name);
    }

    protected function nameFor(Tenant $madrasa): string
    {
        return "madrasa_{$madrasa->getKey()}";
    }

    /** Null: this madrasa's records are in the shared database. */
    private function connectionOf(Tenant $madrasa): ?string
    {
        $place = $madrasa->getAttributes();

        if (! self::enabled()) {
            // Its rows in the shared database are old. Nothing is better than those.
            return ($place['database_state'] ?? null) === null ? null : throw new MadrasaDatabaseUnavailable;
        }
        if (! array_key_exists('database_state', $place) || ! array_key_exists('database_name', $place)) {
            $place = (array) PlatformDatabase::table('tenants')->where('id', $madrasa->getKey())->first(['database_state', 'database_name']);
        }
        if (($place['database_state'] ?? null) === null) {
            return null;
        }
        if ($place['database_state'] !== self::OWN || blank($place['database_name'])) {
            throw new MadrasaDatabaseUnavailable;
        }

        $this->register($name = $this->nameFor($madrasa), (string) $place['database_name']);

        return $name;
    }

    /** A transaction whose saving failed gives no sign, and would leave the platform's side open. */
    private function settle(): void
    {
        foreach (array_keys($this->paired) as $name) {
            if (DB::connection($name)->transactionLevel() === 0) {
                $this->undo($name);
            }
        }
    }

    private function undo(string $name): void
    {
        if (isset($this->paired[$name])) {
            PlatformDatabase::connection()->rollBack($this->paired[$name]);
            unset($this->paired[$name]);
        }
    }
}

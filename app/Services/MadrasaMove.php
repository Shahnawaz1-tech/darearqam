<?php

namespace App\Services;

use App\Jobs\GiveMadrasaItsDatabase;
use App\Models\PlatformAuditLog;
use App\Models\Tenant;
use App\Tenancy\MadrasaDatabases;
use App\Tenancy\PlatformDatabase;
use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Copies a madrasa out of the shared database into one of its own, proves that
 * nothing changed on the way, and only then switches. The rows in the shared
 * database are never changed, so the way back stays open.
 */
class MadrasaMove
{
    /** The steps of a move. While a new madrasa waits, the platform's page shows the one it is at. */
    public const STEPS = [
        'tables' => 'Making the tables',
        'people' => 'Copying the people',
        'records' => 'Copying the records',
        'compare' => 'Comparing the copy with the original',
    ];

    /** A job that has not finished after so many minutes did not run, or was stopped. */
    private const LONG = 15;

    public function __construct(
        private readonly MadrasaDatabaseBuilder $builder,
        private readonly MadrasaRows $rows,
        private readonly MadrasaDatabases $databases,
        private readonly MadrasaPeople $people,
        private readonly MadrasaCodes $codes,
        private readonly MadrasaCounts $counts,
    ) {}

    /**
     * Rows that would lose what they point at: something of another madrasa, or
     * nothing. They are reported and never repaired silently.
     *
     * @return list<string>
     */
    public function problems(Tenant $madrasa): array
    {
        $platform = PlatformDatabase::connection();
        $found = [];

        foreach ($this->rows->links($platform) as [$table, $column, $parent]) {
            $wrong = $this->rows->shared($table, $madrasa)->whereNotNull("{$table}.{$column}")
                ->whereNotIn("{$table}.{$column}", $this->rows->shared($parent, $madrasa)->select("{$parent}.id"))->count();
            if ($wrong > 0) {
                $found[] = "{$table}.{$column}: {$wrong} rows point at a row in {$parent} that is not of this madrasa";
            }
        }
        $found = [...$found, ...$this->strangeBranches($madrasa, $platform)];
        foreach (array_diff($this->builder->tables(), $this->rows->withoutMadrasa()) as $table) {
            $lost = $platform->table($table)->whereNull('tenant_id')->count();
            if ($lost > 0) {
                $found[] = "{$table}: {$lost} rows belong to no madrasa and are not copied";
            }
        }

        return $found;
    }

    /**
     * @param  Closure(key-of<self::STEPS>): void  $say
     * @return array{tables: int, rows: int, people: int}
     */
    public function copy(Tenant $madrasa, Closure $say): array
    {
        $name = $this->builder->nameFor($madrasa);
        $say('tables');
        $own = $this->builder->build($madrasa, $name);
        $platform = PlatformDatabase::connection();

        $say('people');
        $people = $this->people->refresh($madrasa, $own, $this->rows->people($platform, $madrasa))['listed'];
        $this->copyRows($platform->table('madrasas')->whereIn('id', $platform->table('branches')->where('tenant_id', $madrasa->id)->whereNotNull('madrasa_id')->select('madrasa_id')), $own, 'madrasas');

        $say('records');
        [$rows, $tables] = [0, $this->builder->tables()];
        $own->getSchemaBuilder()->withoutForeignKeyConstraints(function () use ($own, $madrasa, $tables, &$rows): void {
            foreach ($tables as $table) {
                $rows += $this->copyRows($this->rows->shared($table, $madrasa), $own, $table);
            }
        });
        $this->keepNumbering($platform, $own, $tables);

        return ['tables' => count($tables), 'rows' => $rows, 'people' => $people];
    }

    /**
     * Everything that differs between the shared rows and the copy. Two separate
     * checks: every value of every row, and the totals of every amount.
     *
     * @return list<string>
     */
    public function differences(Tenant $madrasa, Connection $own): array
    {
        $platform = PlatformDatabase::connection();
        $found = $this->builder->differences($own);

        foreach ($this->builder->tables() as $table) {
            [$old, $new] = [$this->fingerprint($platform, $this->rows->shared($table, $madrasa), $table), $this->fingerprint($own, $own->table($table), $table)];
            if ($old['rows'] !== $new['rows']) {
                $found[] = "{$table}: {$old['rows']} rows in the shared database, {$new['rows']} in its own";
            } elseif ($old['hash'] !== $new['hash']) {
                $found[] = "{$table}: the same number of rows, but other values";
            }
            foreach ($this->amounts($platform, $table) as $column) {
                [$was, $is] = [$this->rows->shared($table, $madrasa)->sum("{$table}.{$column}"), $own->table($table)->sum($column)];
                if (abs((float) $was - (float) $is) >= 0.00005) {
                    $found[] = "{$table}.{$column}: total {$was} in the shared database, {$is} in its own";
                }
            }
        }

        return [...$found, ...$this->broken($own)];
    }

    /**
     * People who belong to a branch that this madrasa does not have. They see no records at all.
     *
     * @return list<string>
     */
    public function strangeBranches(Tenant $madrasa, Connection $records): array
    {
        $wrong = PlatformDatabase::table('tenant_user')->where('tenant_id', $madrasa->id)->whereNotNull('branch_id')
            ->whereNotIn('branch_id', $records->table('branches')->where('tenant_id', $madrasa->id)->pluck('id')->all())->count();

        return $wrong === 0 ? [] : ["tenant_user.branch_id: {$wrong} people belong to a branch that is not of this madrasa"];
    }

    /**
     * Rows in a madrasa's own database that point at nothing.
     *
     * @return list<string>
     */
    public function broken(Connection $own): array
    {
        $found = [];
        foreach ([...$this->rows->links($own), ...$this->rows->links($own, ['users', 'tenants', 'madrasas'])] as [$table, $column, $parent]) {
            $lost = $own->table($table)->whereNotNull("{$table}.{$column}")
                ->whereNotExists(fn (Builder $query) => $query->selectRaw('1')->from("{$parent} as target")->whereColumn('target.id', "{$table}.{$column}"))->count();
            if ($lost > 0) {
                $found[] = "{$table}.{$column}: {$lost} rows point at a missing row in {$parent}";
            }
        }

        return $found;
    }

    /**
     * A new or approved madrasa gets its database a moment later, from the queue.
     * It stays closed until then. Called inside the transaction that opens it.
     */
    public function begin(Tenant $madrasa): void
    {
        if (! MadrasaDatabases::enabled() || $madrasa->hasOwnDatabase()) {
            return;
        }

        $madrasa->forceFill(['database_state' => MadrasaDatabases::PREPARING, 'database_note' => null, 'database_since' => now()])->save();
        GiveMadrasaItsDatabase::dispatch($madrasa->id)->afterCommit();
    }

    /** Its database is being made at this moment, so nobody else should begin with it. */
    public function busy(Tenant $madrasa): bool
    {
        return $madrasa->waitsForDatabase() && $madrasa->database_state === MadrasaDatabases::PREPARING
            && $madrasa->database_since?->isAfter(now()->subMinutes(self::LONG)) === true;
    }

    /**
     * Copies, checks and switches in one go.
     *
     * @param  Closure(key-of<self::STEPS>): void  $say
     */
    public function run(Tenant $madrasa, Closure $say): void
    {
        $this->builder->clear($madrasa, $this->builder->nameFor($madrasa));
        $this->copy($madrasa, $say);
        $say('compare');
        $different = $this->differences($madrasa, $this->databases->open($madrasa, $this->builder->nameFor($madrasa)));

        if ($different !== []) {
            throw new RuntimeException("The copy is not the same as the original.\n".implode("\n", $different));
        }
        $this->switch($madrasa);
    }

    /** From here on the madrasa works in its own database. */
    public function switch(Tenant $madrasa): void
    {
        PlatformDatabase::connection()->transaction(function () use ($madrasa): void {
            // The steps were written down while it was copied.
            $madrasa->refresh()->forceFill([
                'database_state' => MadrasaDatabases::OWN, 'database_name' => $this->builder->nameFor($madrasa),
                'database_note' => null, 'database_since' => now(),
            ])->save();
            $this->codes->collect($madrasa);
            $this->counts->refresh($madrasa);
            PlatformAuditLog::record(null, 'database_own', null, [], $madrasa);
        });
        // Whoever joined after the people were copied.
        $this->people->refresh($madrasa, $this->databases->connection($madrasa) ?? throw new RuntimeException('It was not switched.'));
    }

    /** Only while both sides are still the same: records made since the move exist nowhere else. */
    public function back(Tenant $madrasa): void
    {
        $own = $this->databases->connection($madrasa) ?? throw new RuntimeException('This madrasa is in the shared database.');
        $different = $this->differences($madrasa, $own);

        if ($different !== []) {
            throw new RuntimeException("Not switched back: its own database has changed since the move.\n".implode("\n", $different));
        }

        PlatformDatabase::connection()->transaction(function () use ($madrasa): void {
            $madrasa->forceFill([
                'database_state' => null, 'database_name' => null, 'database_note' => null,
                'database_since' => null, 'students_count' => null, 'branches_count' => null,
            ])->save();
            PlatformDatabase::table('madrasa_codes')->where('tenant_id', $madrasa->id)->delete();
            PlatformAuditLog::record(null, 'database_shared', null, [], $madrasa);
        });
    }

    private function copyRows(Builder $rows, Connection $own, string $table): int
    {
        $total = 0;
        $platform = PlatformDatabase::connection();
        $made = $this->rows->calculated($own, $table);
        $this->rows->inOrder($platform, $rows, $table, 500, function (Collection $some) use ($own, $table, $made, &$total): void {
            $own->table($table)->insert($some->map(fn (object $row): array => array_diff_key((array) $row, $made))->all());
            $total += $some->count();
        });

        return $total;
    }

    /** @return array{rows: int, hash: string} */
    private function fingerprint(Connection $connection, Builder $rows, string $table): array
    {
        $hash = hash_init('sha256');
        $total = 0;
        $this->rows->inOrder($connection, $rows, $table, 1000, function (Collection $some) use ($hash, &$total): void {
            foreach ($some as $row) {
                $values = (array) $row;
                ksort($values);
                hash_update($hash, serialize($values));
                $total++;
            }
        });

        return ['rows' => $total, 'hash' => hash_final($hash)];
    }

    /** @return list<string> */
    private function amounts(Connection $connection, string $table): array
    {
        return array_column(array_filter($connection->getSchemaBuilder()->getColumns($table),
            fn (array $column): bool => in_array($column['type_name'], ['decimal', 'numeric'], true)), 'name');
    }

    /**
     * The number of a deleted record is not given out again, so numbering goes on where the shared table is.
     *
     * @param  list<string>  $tables
     */
    private function keepNumbering(Connection $platform, Connection $own, array $tables): void
    {
        foreach ($platform->getDriverName() === 'sqlite' ? [] : $tables as $table) {
            $made = (array) $platform->selectOne("SHOW CREATE TABLE `{$table}`");
            if (preg_match('/ AUTO_INCREMENT=(\d+)/', (string) $made['Create Table'], $next) === 1) {
                $own->getPdo()->exec("ALTER TABLE `{$table}` AUTO_INCREMENT = {$next[1]}");
            }
        }
    }
}

<?php

namespace App\Services;

use App\Models\Tenant;
use App\Tenancy\PlatformDatabase;
use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use RuntimeException;
use stdClass;

/**
 * Which rows are of which madrasa, and what hangs on what. Moving, saving and
 * erasing a madrasa all ask here, so they always mean the same rows.
 */
class MadrasaRows
{
    public function __construct(private readonly MadrasaDatabaseBuilder $builder) {}

    /** The rows of one madrasa in a table of the shared database. */
    public function shared(string $table, Tenant $madrasa): Builder
    {
        $platform = PlatformDatabase::connection();
        if (! in_array($table, $this->withoutMadrasa(), true)) {
            return $platform->table($table)->where("{$table}.tenant_id", $madrasa->id);
        }

        // Such a row belongs to whatever it is a part of.
        foreach ($this->links($platform) as [$child, $column, $parent]) {
            if ($child === $table && ! in_array($parent, $this->withoutMadrasa(), true)) {
                return $platform->table($table)->whereIn("{$table}.{$column}", $platform->table($parent)->where('tenant_id', $madrasa->id)->select('id'));
            }
        }

        throw new RuntimeException("Nothing says which madrasa the rows of {$table} belong to.");
    }

    /** The rows of one madrasa where it works: a database of its own holds nobody else's. */
    public function in(Connection $records, string $table, Tenant $madrasa): Builder
    {
        return $records->getName() === PlatformDatabase::name() ? $this->shared($table, $madrasa) : $records->table($table);
    }

    /** @return list<string> Madrasa tables that do not name the madrasa themselves. */
    public function withoutMadrasa(): array
    {
        return once(fn (): array => array_values(array_filter($this->builder->tables(),
            fn (string $table): bool => ! PlatformDatabase::connection()->getSchemaBuilder()->hasColumn($table, 'tenant_id'))));
    }

    /**
     * Links from one madrasa table to another, or to the given tables.
     *
     * @param  list<string>|null  $to
     * @return list<array{string, string, string}> table, column, table it points at
     */
    public function links(Connection $connection, ?array $to = null): array
    {
        $all = $this->foreignKeys($connection);
        $to ??= $this->builder->tables();

        return array_values(array_filter($all, fn (array $link): bool => in_array($link[2], $to, true)));
    }

    /**
     * The madrasa's tables, each one before everything it points at.
     *
     * @return list<string>
     */
    public function childrenFirst(): array
    {
        $left = $this->builder->tables();
        $links = array_filter($this->links(PlatformDatabase::connection()), fn (array $link): bool => $link[0] !== $link[2]);
        $order = [];

        while ($left !== []) {
            $pointedAt = array_column(array_filter($links, fn (array $link): bool => in_array($link[0], $left, true)), 2);
            $free = array_values(array_diff($left, $pointedAt));
            if ($free === []) {
                throw new RuntimeException('These tables point at each other in a circle: '.implode(', ', $left));
            }
            $order = [...$order, ...$free];
            $left = array_values(array_diff($left, $free));
        }

        return $order;
    }

    /** @return list<int> Accounts that this madrasa's records point at, members or not. */
    public function people(Connection $records, Tenant $madrasa): array
    {
        $ids = new Collection;
        foreach ($this->links($records, ['users']) as [$table, $column]) {
            $ids = $ids->merge($this->in($records, $table, $madrasa)->whereNotNull("{$table}.{$column}")->distinct()->pluck("{$table}.{$column}"));
        }

        return array_values($ids->map(fn (mixed $id): int => (int) $id)->unique()->all());
    }

    /** @param  Closure(Collection<int, stdClass>): void  $work */
    public function inOrder(Connection $connection, Builder $rows, string $table, int $size, Closure $work): void
    {
        $columns = $connection->getSchemaBuilder()->getColumnListing($table);
        $rows->select("{$table}.*");

        if (in_array('id', $columns, true)) {
            $rows->chunkById($size, $work, "{$table}.id", 'id');

            return;
        }

        // Tables that only join two others have no number of their own.
        sort($columns);
        foreach ($columns as $column) {
            $rows->orderBy("{$table}.{$column}");
        }
        foreach ($rows->cursor()->chunk($size) as $some) {
            $work(collect($some->all()));
        }
    }

    /** @return array<string, int> Columns that the database works out itself. */
    public function calculated(Connection $connection, string $table): array
    {
        return array_flip(array_column(array_filter($connection->getSchemaBuilder()->getColumns($table),
            fn (array $column): bool => $column['generation'] !== null), 'name'));
    }

    /** @return list<array{string, string, string}> */
    private function foreignKeys(Connection $connection): array
    {
        $name = (string) $connection->getName();

        return once(function () use ($connection, $name): array {
            $links = [];
            foreach ($this->builder->tables() as $table) {
                foreach ($connection->getSchemaBuilder()->getForeignKeys($table) as $key) {
                    if (count($key['columns']) !== 1 || $key['foreign_columns'] !== ['id']) {
                        throw new RuntimeException("A link of {$table} in {$name} has more than one column. The checks do not know that kind yet.");
                    }
                    $links[] = [$table, $key['columns'][0], $key['foreign_table']];
                }
            }

            return $links;
        });
    }
}

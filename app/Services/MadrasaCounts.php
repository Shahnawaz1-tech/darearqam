<?php

namespace App\Services;

use App\Models\Tenant;
use App\Tenancy\MadrasaDatabases;
use App\Tenancy\PlatformDatabase;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

/**
 * Active students and branches of all madrasas, for the platform's pages. Those
 * in the shared database are counted when asked. A madrasa with a database of
 * its own has its numbers kept in tenants.
 */
class MadrasaCounts
{
    public function __construct(private readonly MadrasaDatabases $databases) {}

    /** @return Collection<int, int> by the madrasa's id */
    public function students(): Collection
    {
        return $this->count('students', 'students_count');
    }

    /** @return Collection<int, int> by the madrasa's id */
    public function branches(): Collection
    {
        return $this->count('branches', 'branches_count');
    }

    /**
     * Of one madrasa, counted now, where its records are.
     *
     * @param  'students'|'branches'  $table
     */
    public function now(int $madrasaId, string $table): int
    {
        $madrasa = MadrasaDatabases::enabled() ? Tenant::query()->find($madrasaId) : null;
        // While its own database is being made, the shared one still has the records.
        $connection = ($madrasa?->hasOwnDatabase() ? $this->databases->connection($madrasa) : null) ?? PlatformDatabase::connection();

        return $this->active($table, $connection->table($table)->where("{$table}.tenant_id", $madrasaId))->count();
    }

    /**
     * @param  EloquentBuilder<Tenant>  $madrasas
     * @param  'asc'|'desc'  $direction
     */
    public function orderByStudents(EloquentBuilder $madrasas, string $direction): void
    {
        if (MadrasaDatabases::enabled()) {
            // The same students as in active(). A madrasa that moved out left its old rows behind.
            $madrasas->orderByRaw("CASE WHEN tenants.database_state = 'own' THEN tenants.students_count ELSE (
                SELECT COUNT(*) FROM students WHERE students.tenant_id = tenants.id AND students.status = 'active' AND students.deleted_at IS NULL
            ) END ".$direction);

            return;
        }

        $madrasas->orderBy($this->active('students', PlatformDatabase::table('students'))->selectRaw('COUNT(*)')
            ->whereColumn('students.tenant_id', 'tenants.id'), $direction);
    }

    /** Counts a madrasa with a database of its own again. Others keep no numbers. */
    public function refresh(Tenant $madrasa): void
    {
        $own = $this->databases->connection($madrasa);

        if ($own !== null) {
            PlatformDatabase::table('tenants')->where('id', $madrasa->id)->update([
                'students_count' => $this->active('students', $own->table('students'))->count(),
                'branches_count' => $this->active('branches', $own->table('branches'))->count(),
            ]);
        }
    }

    /** @return Collection<int, int> */
    private function count(string $table, string $kept): Collection
    {
        $shared = $this->active($table, PlatformDatabase::table($table))->whereNotNull('tenant_id')
            ->selectRaw('tenant_id, COUNT(*) as total')->groupBy('tenant_id')->pluck('total', 'tenant_id')
            ->map(fn (mixed $total): int => (int) $total);

        if (! MadrasaDatabases::enabled()) {
            return $shared;
        }

        // A madrasa that moved out leaves its old rows behind. They are not counted.
        $own = PlatformDatabase::table('tenants')->where('database_state', MadrasaDatabases::OWN)->pluck($kept, 'id')
            ->map(fn (mixed $total): int => (int) $total);

        return $shared->diffKeys($own)->union($own);
    }

    private function active(string $table, Builder $query): Builder
    {
        return $table === 'students'
            ? $query->where('students.status', 'active')->whereNull('students.deleted_at')
            : $query->where("{$table}.is_active", true);
    }
}

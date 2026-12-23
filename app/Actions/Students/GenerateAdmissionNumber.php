<?php

namespace App\Actions\Students;

use App\Models\Student;
use App\Models\Tenant;
use App\Support\Homepage\PublicTenant;
use Illuminate\Support\Facades\DB;

class GenerateAdmissionNumber
{
    public function handle(Tenant $tenant, ?string $academicYear = null): string
    {
        return DB::transaction(function () use ($tenant, $academicYear): string {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $year = $academicYear
                ? preg_replace('/[^0-9]/', '', substr($academicYear, 0, 4))
                : now()->format('Y');

            if (! is_string($year) || $year === '') {
                $year = now()->format('Y');
            }

            $prefix = $this->prefix($tenant);
            $sequence = Student::withTrashed()
                ->where('tenant_id', $tenant->id)
                ->count() + 1;

            do {
                $number = sprintf('%s-%d-%s-%04d', $prefix, $tenant->id, $year, $sequence);
                $exists = Student::withTrashed()
                    ->where('tenant_id', $tenant->id)
                    ->where('admission_number', $number)
                    ->exists();
                $sequence++;
            } while ($exists);

            return $number;
        });
    }

    /** DEA are Dar-e-Arqam's initials: kept where they are in use, never given to another madrasa. */
    private function prefix(Tenant $tenant): string
    {
        $inUse = PublicTenant::isConfigured($tenant)
            || Student::withTrashed()->where('tenant_id', $tenant->id)->where('admission_number', 'like', 'DEA-%')->exists();

        return $inUse ? 'DEA' : 'ADM';
    }
}

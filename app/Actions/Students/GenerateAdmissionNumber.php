<?php

namespace App\Actions\Students;

use App\Models\Student;
use App\Models\Tenant;
use App\Services\Admissions\AdmissionOptions;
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

            // Taken from the madrasa's admission settings. Numbers already given do not change.
            $wanted = app(AdmissionOptions::class)->all($tenant)['numbers'];
            $prefix = $wanted['student_prefix'] ?: self::standardPrefix($tenant);
            $digits = max(3, min(6, (int) $wanted['student_digits']));
            $sequence = Student::withTrashed()
                ->where('tenant_id', $tenant->id)
                ->count() + 1;

            do {
                $number = sprintf("%s-%d-%s-%0{$digits}d", $prefix, $tenant->id, $year, $sequence);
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
    public static function standardPrefix(Tenant $tenant): string
    {
        $inUse = PublicTenant::isConfigured($tenant)
            || Student::withTrashed()->where('tenant_id', $tenant->id)->where('admission_number', 'like', 'DEA-%')->exists();

        return $inUse ? 'DEA' : 'ADM';
    }
}

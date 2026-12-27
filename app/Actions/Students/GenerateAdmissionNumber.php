<?php

namespace App\Actions\Students;

use App\Models\Student;
use App\Models\Tenant;
use App\Services\Admissions\AdmissionOptions;
use App\Support\Admissions\ApplicationRules;
use App\Support\Homepage\PublicTenant;
use Illuminate\Support\Facades\DB;

/**
 * DEA-1448-001: the short name of the madrasa, the year of the session, and a
 * number that starts again with every session. Numbers already given do not change.
 */
class GenerateAdmissionNumber
{
    public function handle(Tenant $tenant, ?string $session = null): string
    {
        return DB::transaction(function () use ($tenant, $session): string {
            // Two admissions at the same moment wait for each other here.
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();

            return $this->next($tenant, $session, taking: true);
        });
    }

    /** What the next student of this session gets, unless somebody else is admitted first. */
    public function next(Tenant $tenant, ?string $session = null, bool $taking = false): string
    {
        $wanted = app(AdmissionOptions::class)->all($tenant)['numbers'];
        $start = ($wanted['student_prefix'] ?: self::standardPrefix($tenant)).'-'.self::year($session).'-';
        $last = Student::withTrashed()
            ->where('tenant_id', $tenant->id)
            ->where('admission_number', 'like', $start.'%')
            // Reads what was saved while this admission waited, not what was there when it began.
            ->when($taking, fn ($query) => $query->lockForUpdate())
            ->pluck('admission_number')
            ->map(fn (string $number): string => substr($number, strlen($start)))
            // Typed by hand or imported: "DEA-1448-12-B" is no number to count on from.
            ->filter(fn (string $end): bool => preg_match('/^[0-9]{1,9}$/', $end) === 1)
            ->max(fn (string $end): int => (int) $end) ?? 0;

        return $start.str_pad((string) ($last + 1), max(3, min(6, (int) $wanted['student_digits'])), '0', STR_PAD_LEFT);
    }

    /** The year a session ends in: 1448 for "1447-1448 AH", 2027 for "2026-27". Without a year in its name, this year. */
    public static function year(?string $session): string
    {
        if (preg_match('/([0-9]{4})(?:\s*[-–—\/]\s*([0-9]{4}|[0-9]{2})(?![0-9]))?/u', ApplicationRules::englishDigits((string) $session), $years) !== 1) {
            return now()->format('Y');
        }
        $end = $years[2] ?? '';
        if (strlen($end) !== 2) {
            return $end ?: $years[1];
        }
        $century = (int) substr($years[1], 0, 2);

        // "1999-00" ends in the next century.
        return ($end < substr($years[1], 2) ? $century + 1 : $century).$end;
    }

    /** DEA are Dar-e-Arqam's initials: kept where they are in use, never given to another madrasa. */
    public static function standardPrefix(Tenant $tenant): string
    {
        $inUse = PublicTenant::isConfigured($tenant)
            || Student::withTrashed()->where('tenant_id', $tenant->id)->where('admission_number', 'like', 'DEA-%')->exists();

        return $inUse ? 'DEA' : 'ADM';
    }
}

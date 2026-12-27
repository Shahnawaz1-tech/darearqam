<?php

namespace App\Services;

use App\Models\Tenant;
use App\Tenancy\PlatformDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StudentRollNumberGenerator
{
    public function next(Tenant $tenant, int $classId, int $sessionId): string
    {
        // This tenant row lock serializes allocation and is held until the admission
        // transaction inserts the student, including on engines without row locks
        // for a not-yet-existing sequence row.
        PlatformDatabase::table('tenants')->where('id', $tenant->id)->lockForUpdate()->first();

        DB::table('student_roll_sequences')->insertOrIgnore([
            'tenant_id' => $tenant->id,
            'class_id' => $classId,
            'academic_session_id' => $sessionId,
            'sequence' => DB::table('students')->where('tenant_id', $tenant->id)->where('class_id', $classId)->where('academic_session_id', $sessionId)->count(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $counter = DB::table('student_roll_sequences')
            ->where('tenant_id', $tenant->id)
            ->where('class_id', $classId)
            ->where('academic_session_id', $sessionId)
            ->lockForUpdate()
            ->first();

        do {
            $sequence = $counter->sequence + 1;
            DB::table('student_roll_sequences')->where('id', $counter->id)->update(['sequence' => $sequence, 'updated_at' => now()]);
            $counter->sequence = $sequence;
            $roll = $this->format($tenant, $classId, $sessionId, $sequence);
        } while (DB::table('students')->where('tenant_id', $tenant->id)->where('roll_number', $roll)->exists());

        return $roll;
    }

    private function format(Tenant $tenant, int $classId, int $sessionId, int $sequence): string
    {
        $prefix = (string) config('madrasa.roll_number_prefix', 'R');
        $format = (string) config('madrasa.roll_number_format', '{prefix}-{session}-{class}-{sequence}');
        $session = DB::table('academic_sessions')->where('tenant_id', $tenant->id)->where('id', $sessionId)->value('code') ?? (string) $sessionId;
        $class = (string) $classId;
        $tokens = [
            '{prefix}' => Str::upper(substr(Str::slug($prefix), 0, 5)),
            '{session}' => Str::upper(substr(Str::slug((string) $session), 0, 8)),
            '{class}' => Str::upper(Str::slug((string) $class)),
        ];
        $sequenceText = str_pad((string) $sequence, max(1, min(8, (int) config('madrasa.roll_number_digits', 4))), '0', STR_PAD_LEFT);
        $roll = Str::upper(strtr(str_replace('{sequence}', '', $format), $tokens));
        $roll = preg_replace('/[^A-Z0-9-]/', '', $roll) ?: 'R';
        $suffix = '-'.$sequenceText;

        return rtrim(substr($roll, 0, max(1, 30 - strlen($suffix))), '-').$suffix;
    }
}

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
            $roll = $this->format($tenant, $classId, $sequence);
        } while (DB::table('students')->where('tenant_id', $tenant->id)->where('roll_number', $roll)->exists());

        return $roll;
    }

    private function format(Tenant $tenant, int $classId, int $sequence): string
    {
        $name = (string) DB::table('classes')->where('tenant_id', $tenant->id)->where('id', $classId)->value('name');
        return self::forClass($name, $sequence);
    }

    public static function forClass(string $name, int $sequence): string
    {
        $latin = Str::upper(Str::ascii(trim($name)));
        $prefix = preg_match('/[A-Z]/', $latin, $match) === 1 ? $match[0] : 'C';

        return $prefix.'-'.str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $tenantIds = DB::table('academic_sessions')->distinct()->pluck('tenant_id');

        foreach ($tenantIds as $tenantId) {
            $sessions = DB::table('academic_sessions')
                ->where('tenant_id', $tenantId)
                ->orderBy('id')
                ->get(['id', 'name', 'code']);

            foreach ($sessions as $session) {
                $this->assignLegacyValues($tenantId, $session->code, $session->id);
            }

            foreach ($sessions as $session) {
                $this->assignLegacyValues($tenantId, $session->name, $session->id, true);
            }

            DB::table('classes')
                ->where('tenant_id', $tenantId)
                ->whereNotNull('academic_session_id')
                ->orderBy('id')
                ->get(['id', 'academic_session_id'])
                ->each(function (object $class) use ($tenantId): void {
                    DB::table('class_academic_session')->insertOrIgnore([
                        'tenant_id' => $tenantId,
                        'class_id' => $class->id,
                        'academic_session_id' => $class->academic_session_id,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                });
        }
    }

    private function assignLegacyValues(int $tenantId, string $value, int $sessionId, bool $uniqueName = false): void
    {
        if ($uniqueName && DB::table('academic_sessions')
            ->where('tenant_id', $tenantId)
            ->where('name', $value)
            ->count() !== 1) {
            return;
        }

        DB::table('classes')
            ->where('tenant_id', $tenantId)
            ->whereNull('academic_session_id')
            ->where('session', $value)
            ->update(['academic_session_id' => $sessionId]);

        DB::table('students')
            ->where('tenant_id', $tenantId)
            ->whereNull('academic_session_id')
            ->where('academic_year', $value)
            ->update(['academic_session_id' => $sessionId]);

        DB::table('students')
            ->where('tenant_id', $tenantId)
            ->whereNull('academic_session_id')
            ->where(function ($query) use ($value): void {
                $query->whereNull('academic_year')
                    ->orWhere('academic_year', '')
                    ->orWhere('academic_year', $value);
            })
            ->where('session', $value)
            ->update(['academic_session_id' => $sessionId]);

        DB::table('student_enrollments')
            ->where('tenant_id', $tenantId)
            ->whereNull('academic_session_id')
            ->where('academic_year', $value)
            ->update(['academic_session_id' => $sessionId]);
    }

    public function down(): void {}
};

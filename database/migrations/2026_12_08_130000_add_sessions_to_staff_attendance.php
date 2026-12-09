<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('staff_attendances')) {
            return;
        }

        if (! Schema::hasColumn('staff_attendances', 'session')) {
            Schema::table('staff_attendances', function (Blueprint $table): void {
                $table->string('session', 20)->default('daily')->after('date');
            });
        }

        if (Schema::hasIndex('staff_attendances', 'staff_attendances_tenant_id_user_id_date_unique')) {
            Schema::table('staff_attendances', function (Blueprint $table): void {
                $table->dropUnique('staff_attendances_tenant_id_user_id_date_unique');
            });
        }

        if (! Schema::hasIndex('staff_attendances', 'staff_attendance_user_date_session_unique')) {
            Schema::table('staff_attendances', function (Blueprint $table): void {
                $table->unique(['tenant_id', 'user_id', 'date', 'session'], 'staff_attendance_user_date_session_unique');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('staff_attendances') || ! Schema::hasColumn('staff_attendances', 'session')) {
            return;
        }

        $hasMultipleSessions = DB::table('staff_attendances')
            ->select('tenant_id', 'user_id', 'date')
            ->groupBy('tenant_id', 'user_id', 'date')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasMultipleSessions) {
            throw new RuntimeException('Cannot roll back staff attendance sessions while multiple session records exist for a day.');
        }

        Schema::table('staff_attendances', function (Blueprint $table): void {
            $table->dropUnique('staff_attendance_user_date_session_unique');
            $table->dropColumn('session');
            $table->unique(['tenant_id', 'user_id', 'date']);
        });
    }
};

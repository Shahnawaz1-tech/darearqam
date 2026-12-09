<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tenants', 'attendance_alert_settings')) {
            Schema::table('tenants', function (Blueprint $table): void {
                $table->json('attendance_alert_settings')->nullable();
            });
        }

        if (Schema::hasTable('student_guardians') && ! Schema::hasColumn('student_guardians', 'can_receive_attendance_alerts')) {
            Schema::table('student_guardians', function (Blueprint $table): void {
                $table->boolean('can_receive_attendance_alerts')->default(false);
            });
        }

        if (! Schema::hasTable('attendance_alert_logs')) {
            Schema::create('attendance_alert_logs', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
                $table->foreignId('student_id')->constrained()->cascadeOnDelete();
                $table->string('alert_type', 20);
                $table->date('alert_date');
                $table->string('session', 20);
                $table->unsignedSmallInteger('occurrences');
                $table->string('status', 20)->default('pending');
                $table->json('delivery_results')->nullable();
                $table->timestamps();
                $table->unique(['tenant_id', 'student_id', 'alert_type', 'alert_date'], 'attendance_alert_daily_unique');
                $table->index(['tenant_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_alert_logs');
        if (Schema::hasTable('student_guardians') && Schema::hasColumn('student_guardians', 'can_receive_attendance_alerts')) {
            Schema::table('student_guardians', function (Blueprint $table): void {
                $table->dropColumn('can_receive_attendance_alerts');
            });
        }
        if (Schema::hasColumn('tenants', 'attendance_alert_settings')) {
            Schema::table('tenants', function (Blueprint $table): void {
                $table->dropColumn('attendance_alert_settings');
            });
        }
    }
};

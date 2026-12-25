<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Attendance: settings, arrival and departure, submission of registers,
 * corrections, the scan log, an audit trail for staff, and leave of teachers
 * and staff. Only new tables and nullable columns. No record is changed except
 * that older alerts get the key that keeps an alert from going out twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->json('attendance_settings')->nullable();
        });

        // The columns of MySQL already hold all six words. SQLite still checks for the first four.
        if (DB::getDriverName() === 'sqlite') {
            foreach (['attendances', 'staff_attendances'] as $name) {
                Schema::table($name, fn (Blueprint $table) => $table->string('status', 20)->default('present')->change());
            }
        }

        // Teachers and staff ask for leave in the same table as students.
        Schema::table('leave_requests', function (Blueprint $table): void {
            $table->unsignedBigInteger('student_id')->nullable()->change();
        });
        Schema::table('leave_requests', function (Blueprint $table): void {
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('document_path')->nullable();
            $table->string('document_name', 150)->nullable();
            $table->index(['tenant_id', 'status', 'from_date', 'to_date'], 'leave_requests_days_idx');
        });

        Schema::table('attendances', function (Blueprint $table): void {
            $table->time('check_in')->nullable();
            $table->time('check_out')->nullable();
            // manual, qr, desk, offline, leave, correction or submission.
            $table->string('source', 20)->nullable();
            $table->foreignId('leave_request_id')->nullable()->constrained('leave_requests')->nullOnDelete();
            $table->index(['tenant_id', 'date', 'session', 'status'], 'attendances_day_status_idx');
        });
        Schema::table('staff_attendances', function (Blueprint $table): void {
            $table->string('source', 20)->nullable();
            $table->foreignId('leave_request_id')->nullable()->constrained('leave_requests')->nullOnDelete();
        });

        Schema::create('attendance_corrections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            // Exactly one of the two is filled.
            $table->foreignId('student_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->foreignId('class_id')->nullable()->constrained('classes')->nullOnDelete();
            $table->date('date');
            $table->string('session', 20);
            $table->string('current_status', 20)->nullable();
            $table->string('requested_status', 20);
            $table->time('check_in')->nullable();
            $table->time('check_out')->nullable();
            $table->text('reason');
            $table->string('status', 20)->default('pending');
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'status', 'date'], 'attendance_corrections_status_idx');
        });

        Schema::table('student_attendance_histories', function (Blueprint $table): void {
            $table->string('source', 20)->nullable();
            $table->json('details')->nullable();
            $table->foreignId('correction_id')->nullable()->constrained('attendance_corrections')->nullOnDelete();
            $table->foreignId('leave_request_id')->nullable()->constrained('leave_requests')->nullOnDelete();
            $table->index(['tenant_id', 'created_at'], 'student_attendance_histories_recent_idx');
        });

        Schema::create('staff_attendance_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->date('date');
            $table->string('session', 40);
            $table->string('previous_status', 20)->nullable();
            $table->string('new_status', 20);
            $table->text('reason')->nullable();
            $table->string('source', 20)->nullable();
            $table->json('details')->nullable();
            $table->foreignId('correction_id')->nullable()->constrained('attendance_corrections')->nullOnDelete();
            $table->foreignId('leave_request_id')->nullable()->constrained('leave_requests')->nullOnDelete();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['tenant_id', 'user_id', 'date'], 'staff_attendance_histories_person_idx');
            $table->index(['tenant_id', 'created_at'], 'staff_attendance_histories_recent_idx');
        });

        Schema::create('attendance_submissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            // 0 is the whole class. A nullable column would let the same register in twice.
            $table->unsignedBigInteger('section_key')->default(0);
            $table->date('date');
            $table->string('session', 20);
            $table->unsignedSmallInteger('students');
            $table->unsignedSmallInteger('marked');
            $table->boolean('is_late')->default(false);
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at');
            $table->timestamps();
            $table->unique(['tenant_id', 'class_id', 'section_key', 'date', 'session'], 'attendance_submissions_once');
            $table->index(['tenant_id', 'date', 'session'], 'attendance_submissions_day_idx');
        });

        Schema::create('attendance_scans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('credential_id')->nullable()->constrained('attendance_qr_credentials')->nullOnDelete();
            $table->foreignId('student_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->date('date');
            $table->string('session', 20)->nullable();
            $table->string('direction', 3)->default('in');
            // card or manual.
            $table->string('method', 10);
            // recorded, left, duplicate, unchanged or refused.
            $table->string('outcome', 20);
            $table->string('reason', 40)->nullable();
            $table->foreignId('scanned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['tenant_id', 'created_at'], 'attendance_scans_recent_idx');
        });

        // One alert per event: an absence in the morning and one in the evening are two.
        Schema::table('attendance_alert_logs', function (Blueprint $table): void {
            $table->string('event_key', 80)->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('sent_at')->nullable();
        });
        DB::table('attendance_alert_logs')->whereNull('event_key')->orderBy('id')->chunkById(500, function ($logs): void {
            foreach ($logs as $log) {
                DB::table('attendance_alert_logs')->where('id', $log->id)
                    ->update(['event_key' => $log->alert_type.':'.substr((string) $log->alert_date, 0, 10)]);
            }
        });
        Schema::table('attendance_alert_logs', fn (Blueprint $table) => $table->unique(['tenant_id', 'student_id', 'event_key'], 'attendance_alert_event_unique'));
        Schema::table('attendance_alert_logs', fn (Blueprint $table) => $table->dropUnique('attendance_alert_daily_unique'));
    }

    public function down(): void
    {
        if (DB::table('leave_requests')->whereNull('student_id')->exists()) {
            throw new RuntimeException('Leave of teachers or staff is recorded. Rolling back would lose it, so nothing was changed.');
        }
        $repeated = DB::table('attendance_alert_logs')->select('tenant_id', 'student_id', 'alert_type', 'alert_date')
            ->groupBy('tenant_id', 'student_id', 'alert_type', 'alert_date')->havingRaw('COUNT(*) > 1')->exists();
        if ($repeated) {
            throw new RuntimeException('Some students have two alerts of one kind on one day. The older table cannot hold them, so nothing was changed.');
        }

        Schema::table('attendance_alert_logs', fn (Blueprint $table) => $table->unique(['tenant_id', 'student_id', 'alert_type', 'alert_date'], 'attendance_alert_daily_unique'));
        Schema::table('attendance_alert_logs', fn (Blueprint $table) => $table->dropUnique('attendance_alert_event_unique'));
        Schema::table('attendance_alert_logs', fn (Blueprint $table) => $table->dropColumn(['event_key', 'attempts', 'sent_at']));

        Schema::dropIfExists('attendance_scans');
        Schema::dropIfExists('attendance_submissions');
        Schema::dropIfExists('staff_attendance_histories');

        Schema::table('student_attendance_histories', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('correction_id');
            $table->dropConstrainedForeignId('leave_request_id');
        });
        // MySQL dropped its own index for the foreign key when ours began with the same column. It needs one again.
        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('student_attendance_histories', fn (Blueprint $table) => $table->index('tenant_id', 'student_attendance_histories_tenant_id_foreign'));
        }
        Schema::table('student_attendance_histories', function (Blueprint $table): void {
            $table->dropIndex('student_attendance_histories_recent_idx');
            $table->dropColumn(['source', 'details']);
        });
        Schema::dropIfExists('attendance_corrections');

        Schema::table('staff_attendances', fn (Blueprint $table) => $table->dropConstrainedForeignId('leave_request_id'));
        Schema::table('staff_attendances', fn (Blueprint $table) => $table->dropColumn('source'));
        Schema::table('attendances', fn (Blueprint $table) => $table->dropConstrainedForeignId('leave_request_id'));
        Schema::table('attendances', fn (Blueprint $table) => $table->dropIndex('attendances_day_status_idx'));
        Schema::table('attendances', fn (Blueprint $table) => $table->dropColumn(['check_in', 'check_out', 'source']));

        Schema::table('leave_requests', fn (Blueprint $table) => $table->dropConstrainedForeignId('user_id'));
        Schema::table('leave_requests', fn (Blueprint $table) => $table->dropIndex('leave_requests_days_idx'));
        Schema::table('leave_requests', fn (Blueprint $table) => $table->dropColumn(['document_path', 'document_name']));
        Schema::table('leave_requests', fn (Blueprint $table) => $table->unsignedBigInteger('student_id')->nullable(false)->change());

        Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn('attendance_settings'));
    }
};

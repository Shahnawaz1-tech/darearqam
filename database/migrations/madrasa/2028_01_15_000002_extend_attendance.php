<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Attendance: reminders to teachers, what became of a WhatsApp message, more
 * room in a leave request, and cards that end or carry a barcode. Only a new
 * table and nullable columns; no record is changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        // One row for each register that is due and not handed in yet.
        Schema::create('attendance_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            // 0 are the students without a section. A nullable column would let the same register in twice.
            $table->unsignedBigInteger('section_key')->default(0);
            $table->date('date');
            $table->string('session', 20);
            // pending, overdue or submitted.
            $table->string('status', 20)->default('pending');
            $table->json('teacher_ids')->nullable();
            $table->unsignedTinyInteger('reminders')->default(0);
            $table->timestamp('last_reminded_at')->nullable();
            $table->timestamp('overdue_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'class_id', 'section_key', 'date', 'session'], 'attendance_requests_once');
            $table->index(['tenant_id', 'date', 'session', 'status'], 'attendance_requests_day_idx');
        });

        Schema::table('attendance_alert_logs', function (Blueprint $table): void {
            $table->string('whatsapp_id', 128)->nullable()->index('attendance_alert_logs_whatsapp_idx');
            // sent, delivered, read or failed, as WhatsApp reports it afterwards.
            $table->string('whatsapp_status', 12)->nullable();
            $table->timestamp('whatsapp_at')->nullable();
        });

        Schema::table('leave_requests', fn (Blueprint $table) => $table->text('remarks')->nullable());

        Schema::table('attendance_qr_credentials', function (Blueprint $table): void {
            $table->date('expires_on')->nullable();
            // A lost card is refused until somebody makes a new one or lifts this.
            $table->timestamp('blocked_at')->nullable();
            // Short enough to print as a barcode, and as hard to guess as a password.
            $table->string('barcode', 20)->nullable()->unique('attendance_qr_barcode_unique');
        });
    }

    public function down(): void
    {
        Schema::table('attendance_qr_credentials', function (Blueprint $table): void {
            $table->dropUnique('attendance_qr_barcode_unique');
        });
        Schema::table('attendance_qr_credentials', fn (Blueprint $table) => $table->dropColumn(['expires_on', 'blocked_at', 'barcode']));
        Schema::table('leave_requests', fn (Blueprint $table) => $table->dropColumn('remarks'));
        Schema::table('attendance_alert_logs', function (Blueprint $table): void {
            $table->dropIndex('attendance_alert_logs_whatsapp_idx');
        });
        Schema::table('attendance_alert_logs', fn (Blueprint $table) => $table->dropColumn(['whatsapp_id', 'whatsapp_status', 'whatsapp_at']));
        Schema::dropIfExists('attendance_requests');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * New columns only, so staff can enter the timetable, homework, leave
 * decisions and messages that students and parents already read.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('timetable_slots', function (Blueprint $table): void {
            $table->foreignId('subject_id')->nullable()->constrained('subjects')->nullOnDelete();
            // Without its section a period would turn into one for the whole class.
            $table->foreignId('section_id')->nullable()->constrained('student_sections')->cascadeOnDelete();
        });

        Schema::table('homework', function (Blueprint $table): void {
            $table->foreignId('subject_id')->nullable()->constrained('subjects')->nullOnDelete();
            $table->foreignId('section_id')->nullable()->constrained('student_sections')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('total_marks')->nullable();
        });

        Schema::table('leave_requests', function (Blueprint $table): void {
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('decision_note')->nullable();
        });

        Schema::table('parent_messages', function (Blueprint $table): void {
            $table->foreignId('sender_id')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('parent_messages', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('sender_id');
        });
        Schema::table('leave_requests', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('requested_by');
            $table->dropColumn('decision_note');
        });
        Schema::table('homework', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('subject_id');
            $table->dropConstrainedForeignId('section_id');
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn('total_marks');
        });
        Schema::table('timetable_slots', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('subject_id');
            $table->dropConstrainedForeignId('section_id');
        });
    }
};

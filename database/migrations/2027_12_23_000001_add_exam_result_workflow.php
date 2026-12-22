<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Additive only. Existing columns and rows are left as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->json('result_settings')->nullable();
        });

        Schema::table('exams', function (Blueprint $table): void {
            // The madrasa's grade rules as they stood when results were published.
            $table->json('result_rules')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->timestamp('datesheet_announced_at')->nullable();
        });

        // One row per paper of an exam, with its own total and pass marks.
        Schema::table('exam_subjects', function (Blueprint $table): void {
            $table->foreignId('subject_id')->nullable()->constrained('subjects')->nullOnDelete();
            $table->unsignedSmallInteger('passing_marks')->nullable();
            $table->unique(['exam_id', 'subject_id']);
        });

        Schema::table('results', function (Blueprint $table): void {
            $table->boolean('is_absent')->default(false);
        });

        // Full grade name. The older "grade" column is too short for some names.
        Schema::table('student_exam_summaries', function (Blueprint $table): void {
            $table->string('grade_label', 40)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('student_exam_summaries', fn (Blueprint $table) => $table->dropColumn('grade_label'));
        Schema::table('results', fn (Blueprint $table) => $table->dropColumn('is_absent'));
        Schema::table('exam_subjects', function (Blueprint $table): void {
            $table->dropUnique(['exam_id', 'subject_id']);
            $table->dropConstrainedForeignId('subject_id');
            $table->dropColumn('passing_marks');
        });
        Schema::table('exams', fn (Blueprint $table) => $table->dropColumn([
            'result_rules', 'cancelled_at', 'cancel_reason', 'datesheet_announced_at',
        ]));
        Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn('result_settings'));
    }
};

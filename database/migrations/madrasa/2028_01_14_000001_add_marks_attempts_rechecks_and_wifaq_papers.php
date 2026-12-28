<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * An exam gets its academic session, the sections it is for and the last day
 * for marks. Every sheet of marks a teacher submits is kept, and so is every
 * request to correct a mark after that. A Wifaq result gets its subjects.
 * What is there already keeps its meaning: whole class, no last day, nothing submitted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exams', function (Blueprint $table): void {
            $table->foreignId('academic_session_id')->nullable()->after('academic_year')->constrained('academic_sessions')->nullOnDelete();
            // Teachers may enter marks up to and including this day. Empty: no last day.
            $table->date('marks_due_on')->nullable()->after('academic_session_id');
        });

        // The exams of this madrasa that are for some sections only. No row: the whole class.
        Schema::create('exam_sections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $table->foreignId('section_id')->constrained('student_sections')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['exam_id', 'section_id'], 'exam_sections_once');
        });

        // One row for each student each time a teacher submits a paper, with the mark as it was then.
        Schema::create('exam_mark_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->unsignedSmallInteger('attempt');
            $table->unsignedInteger('marks_obtained');
            $table->boolean('is_absent')->default(false);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            // The office opened the paper again: this attempt no longer counts towards the limit.
            $table->timestamp('reopened_at')->nullable();
            $table->foreignId('reopened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['exam_id', 'subject_id', 'student_id', 'attempt'], 'exam_mark_attempts_once');
        });

        Schema::create('exam_rechecks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('status', 20)->default('pending');
            // 1 while it waits or may be used, empty afterwards: so one mark has one open request.
            $table->unsignedTinyInteger('is_open')->nullable()->default(1);
            $table->text('reason');
            $table->unsignedInteger('original_marks')->nullable();
            $table->boolean('original_absent')->default(false);
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->unsignedInteger('corrected_marks')->nullable();
            $table->boolean('corrected_absent')->default(false);
            $table->foreignId('corrected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('corrected_at')->nullable();
            $table->timestamps();
            $table->unique(['exam_id', 'subject_id', 'student_id', 'is_open'], 'exam_rechecks_one_open');
            $table->index(['tenant_id', 'status'], 'exam_rechecks_status_idx');
        });

        Schema::table('student_exam_summaries', function (Blueprint $table): void {
            // Subjects that had no mark when the office published anyway. Empty: the result is complete.
            $table->json('missing_subjects')->nullable()->after('position');
        });

        // The subjects of one Wifaq darja in one year, with their marks.
        Schema::create('wifaq_papers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->string('level', 30);
            $table->string('name', 120);
            $table->unsignedSmallInteger('total_marks');
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->unique(['tenant_id', 'year', 'level', 'name'], 'wifaq_papers_name_unique');
        });

        Schema::create('wifaq_marks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('wifaq_entry_id')->constrained('wifaq_entries')->cascadeOnDelete();
            $table->foreignId('wifaq_paper_id')->constrained('wifaq_papers')->cascadeOnDelete();
            $table->unsignedSmallInteger('marks_obtained')->nullable();
            $table->boolean('is_absent')->default(false);
            $table->timestamps();
            $table->unique(['wifaq_entry_id', 'wifaq_paper_id'], 'wifaq_marks_once');
        });

        $this->linkSessions();
    }

    public function down(): void
    {
        Schema::dropIfExists('wifaq_marks');
        Schema::dropIfExists('wifaq_papers');
        Schema::table('student_exam_summaries', fn (Blueprint $table) => $table->dropColumn('missing_subjects'));
        Schema::dropIfExists('exam_rechecks');
        Schema::dropIfExists('exam_mark_attempts');
        Schema::dropIfExists('exam_sections');
        Schema::table('exams', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('academic_session_id');
            $table->dropColumn('marks_due_on');
        });
    }

    /** Exams name their session so far. Those that name one of the madrasa's own are tied to it; the rest keep the name. */
    private function linkSessions(): void
    {
        foreach (DB::table('academic_sessions')->orderBy('id')->get(['id', 'tenant_id', 'name']) as $session) {
            DB::table('exams')->where('tenant_id', $session->tenant_id)->whereNull('academic_session_id')
                ->where('academic_year', mb_substr((string) $session->name, 0, 20))
                ->update(['academic_session_id' => $session->id]);
        }
    }
};

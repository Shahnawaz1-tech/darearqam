<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lets a subject be taught in some sections only, and by another teacher in
 * each of them. The class diary gets a section, a subject and the classwork,
 * and an exam paper gets an end, a supervisor and the sections that wrote it.
 * Everything there is already keeps its meaning: whole class, one teacher, no end.
 */
return new class extends Migration
{
    private const ONE_A_DAY = ['tenant_id', 'class_id', 'teacher_id', 'date'];

    public function up(): void
    {
        Schema::create('section_subject', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('section_id')->constrained('student_sections')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            // Empty: the teacher of the subject teaches this section too.
            $table->foreignId('teacher_id')->nullable()->constrained('users')->nullOnDelete();
            // The class learns the subject only in the sections marked so.
            $table->boolean('is_limit')->default(false);
            $table->timestamps();
            $table->unique(['section_id', 'subject_id'], 'section_subject_once');
            $table->index(['tenant_id', 'teacher_id'], 'section_subject_teacher_idx');
        });

        Schema::table('class_diary', function (Blueprint $table): void {
            $table->foreignId('section_id')->nullable()->after('class_id')->constrained('student_sections')->nullOnDelete();
            $table->foreignId('subject_id')->nullable()->after('section_id')->constrained('subjects')->nullOnDelete();
            $table->text('classwork')->nullable()->after('topic');
            // Takes over from the unique index below, which a foreign key leans on.
            $table->index(['tenant_id', 'class_id', 'date'], 'class_diary_day_idx');
        });
        // A teacher may now write one entry for each section and subject of a day.
        $single = Schema::hasIndex('class_diary', self::ONE_A_DAY, 'unique');
        Schema::table('class_diary', function (Blueprint $table) use ($single): void {
            // Plain where the change was undone after more had been written.
            $single ? $table->dropUnique(self::ONE_A_DAY) : $table->dropIndex(self::ONE_A_DAY);
        });

        Schema::table('exam_subjects', function (Blueprint $table): void {
            // Which sections wrote the paper, kept when the results are published. Empty: the whole class.
            $table->json('section_ids')->nullable()->after('subject_id');
            $table->time('ends_at')->nullable()->after('time');
            $table->foreignId('supervisor_id')->nullable()->after('hall')->constrained('users')->nullOnDelete();
        });
    }

    /** The old rule of one diary entry a day comes back only where nobody has written more. No entry is removed for it. */
    public function down(): void
    {
        // Asked first: MySQL cannot take back half of a change.
        $single = ! DB::table('class_diary')->select(self::ONE_A_DAY)->groupBy(self::ONE_A_DAY)->havingRaw('count(*) > 1')->exists();

        Schema::table('exam_subjects', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('supervisor_id');
            $table->dropColumn(['ends_at', 'section_ids']);
        });

        Schema::table('class_diary', function (Blueprint $table) use ($single): void {
            $single ? $table->unique(self::ONE_A_DAY) : $table->index(self::ONE_A_DAY);
        });
        Schema::table('class_diary', function (Blueprint $table): void {
            $table->dropIndex('class_diary_day_idx');
            $table->dropConstrainedForeignId('subject_id');
            $table->dropConstrainedForeignId('section_id');
            $table->dropColumn('classwork');
        });

        Schema::dropIfExists('section_subject');
    }
};

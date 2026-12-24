<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The life of a session (closed, archived), who leads a class and a section,
 * and a history of placements, teachers and academic changes. Everything here
 * is new or nullable, so existing records keep working as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('academic_sessions', function (Blueprint $table): void {
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('archived_at')->nullable();
        });

        Schema::table('classes', function (Blueprint $table): void {
            $table->foreignId('class_teacher_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamp('archived_at')->nullable();
        });

        Schema::table('student_sections', function (Blueprint $table): void {
            $table->string('code', 30)->nullable();
            $table->foreignId('assistant_teacher_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamp('archived_at')->nullable();
            // The code first: MySQL would take an index that begins with a foreign key for that key, and then never let it go.
            $table->unique(['code', 'class_id'], 'student_sections_class_code_unique');
        });

        Schema::table('subjects', function (Blueprint $table): void {
            $table->boolean('is_compulsory')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamp('archived_at')->nullable();
        });

        Schema::table('teacher_class', function (Blueprint $table): void {
            // Given by a role (class, section or subject teacher) and taken back with it.
            $table->boolean('is_automatic')->default(false);
        });

        // An enum cannot hold "repeated". The words already stored stay valid.
        Schema::table('student_enrollments', function (Blueprint $table): void {
            $table->string('status', 20)->default('active')->change();
        });

        Schema::create('academic_activities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 40);
            $table->string('subject_type', 30);
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('title', 150);
            $table->json('details')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'created_at'], 'academic_activities_recent_idx');
            $table->index(['tenant_id', 'subject_type', 'subject_id'], 'academic_activities_subject_idx');
        });

        Schema::create('student_placements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('enrollment_id')->nullable()->constrained('student_enrollments')->nullOnDelete();
            // One promotion of many students.
            $table->uuid('batch_id')->nullable();
            $table->string('kind', 20);
            $table->foreignId('from_session_id')->nullable()->constrained('academic_sessions')->nullOnDelete();
            $table->foreignId('to_session_id')->nullable()->constrained('academic_sessions')->nullOnDelete();
            $table->foreignId('from_class_id')->nullable()->constrained('classes')->nullOnDelete();
            $table->foreignId('to_class_id')->nullable()->constrained('classes')->nullOnDelete();
            $table->foreignId('from_section_id')->nullable()->constrained('student_sections')->nullOnDelete();
            $table->foreignId('to_section_id')->nullable()->constrained('student_sections')->nullOnDelete();
            $table->date('effective_on');
            $table->string('reason', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['tenant_id', 'effective_on'], 'student_placements_date_idx');
            $table->index(['tenant_id', 'student_id'], 'student_placements_student_idx');
            $table->index(['tenant_id', 'batch_id'], 'student_placements_batch_idx');
        });

        Schema::create('teacher_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('section_id')->nullable()->constrained('student_sections')->nullOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained('subjects')->nullOnDelete();
            $table->string('role', 20);
            // Unknown for the roles that were there before this history.
            $table->date('started_on')->nullable();
            $table->date('ended_on')->nullable();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['tenant_id', 'class_id', 'ended_on'], 'teacher_assignments_class_idx');
            $table->index(['tenant_id', 'user_id', 'ended_on'], 'teacher_assignments_user_idx');
        });

        $this->alignSections();
        $this->recordTeachers();
    }

    /**
     * Changing only the section on a student's form used to leave the open
     * enrollment in the old section. The student's own record is what every
     * list shows, so the open enrollment follows it. Closed ones are history
     * and are not touched.
     */
    private function alignSections(): void
    {
        DB::table('student_enrollments')
            ->join('students', 'students.id', '=', 'student_enrollments.student_id')
            ->where('student_enrollments.status', 'active')
            ->whereColumn('students.class_id', 'student_enrollments.class_id')
            ->whereNotNull('students.section_id')
            ->where(fn ($query) => $query->whereNull('student_enrollments.section_id')
                ->orWhereColumn('student_enrollments.section_id', '!=', 'students.section_id'))
            ->select(['student_enrollments.id', 'students.section_id'])
            ->orderBy('student_enrollments.id')
            ->get()
            ->each(fn (object $row) => DB::table('student_enrollments')->where('id', $row->id)->update(['section_id' => $row->section_id]));
    }

    /**
     * The teachers already named for sections and subjects, and those with the
     * plain right to a class, begin the history. Named ones may open the class,
     * as anyone named from now on.
     */
    private function recordTeachers(): void
    {
        $classes = DB::table('classes')->where('is_active', true)->select('id');
        $section = DB::table('student_sections')->where('is_active', true)->whereNotNull('teacher_id')->whereIn('class_id', $classes)
            ->select(['tenant_id', 'teacher_id as user_id', 'class_id', 'id as section_id'])->selectRaw('null as subject_id, ? as role', ['section_teacher']);
        $own = DB::table('subjects')->where('is_active', true)->whereNotNull('teacher_id')->whereIn('class_id', $classes)
            ->select(['tenant_id', 'teacher_id as user_id', 'class_id'])->selectRaw('null as section_id')->addSelect('id as subject_id')->selectRaw('? as role', ['subject_teacher']);
        $shared = DB::table('class_subject')->join('subjects', 'subjects.id', '=', 'class_subject.subject_id')
            ->where('subjects.is_active', true)->whereNotNull('subjects.teacher_id')->whereIn('class_subject.class_id', $classes)
            ->select(['subjects.tenant_id', 'subjects.teacher_id as user_id', 'class_subject.class_id'])->selectRaw('null as section_id')->addSelect('subjects.id as subject_id')->selectRaw('? as role', ['subject_teacher']);
        $plain = DB::table('teacher_class')->whereIn('class_id', $classes)
            ->select(['tenant_id', 'user_id', 'class_id'])->selectRaw('null as section_id, null as subject_id, ? as role', ['teacher']);

        $teachers = DB::table('tenant_user')->whereNull('suspended_at')->whereIn('role', ['staff', 'member'])->get(['tenant_id', 'user_id'])
            ->map(fn (object $row): string => "{$row->tenant_id}|{$row->user_id}")->flip();
        $rows = $section->get()->concat($own->get())->concat($shared->get())->concat($plain->get())
            ->filter(fn (object $row): bool => $teachers->has("{$row->tenant_id}|{$row->user_id}"))
            ->unique(fn (object $row): string => implode('|', (array) $row));
        $times = ['created_at' => now(), 'updated_at' => now()];
        foreach ($rows->chunk(200) as $chunk) {
            DB::table('teacher_assignments')->insert($chunk->map(fn (object $row): array => [...(array) $row, 'started_on' => null, ...$times])->values()->all());
        }

        $right = fn (object $row): string => "{$row->tenant_id}|{$row->user_id}|{$row->class_id}";
        $rights = DB::table('teacher_class')->whereNull('course_id')->get(['tenant_id', 'user_id', 'class_id'])->map($right)->flip();
        foreach ($rows->where('role', '!=', 'teacher')->unique($right)->reject(fn (object $row): bool => $rights->has($right($row)))->chunk(200) as $chunk) {
            DB::table('teacher_class')->insert($chunk->map(fn (object $row): array => [
                'tenant_id' => $row->tenant_id, 'user_id' => $row->user_id, 'class_id' => $row->class_id, 'course_id' => null, 'is_automatic' => true, ...$times,
            ])->values()->all());
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_assignments');
        Schema::dropIfExists('student_placements');
        Schema::dropIfExists('academic_activities');

        // The older column does not know this word.
        DB::table('student_enrollments')->where('status', 'repeated')->update(['status' => 'completed']);
        Schema::table('student_enrollments', function (Blueprint $table): void {
            $table->enum('status', ['active', 'promoted', 'transferred', 'completed', 'withdrawn'])->default('active')->change();
        });

        DB::table('teacher_class')->where('is_automatic', true)->delete();
        Schema::table('teacher_class', fn (Blueprint $table) => $table->dropColumn('is_automatic'));
        Schema::table('subjects', fn (Blueprint $table) => $table->dropColumn(['is_compulsory', 'sort_order', 'archived_at']));
        Schema::table('student_sections', function (Blueprint $table): void {
            $table->dropUnique('student_sections_class_code_unique');
            $table->dropConstrainedForeignId('assistant_teacher_id');
            $table->dropColumn(['code', 'sort_order', 'archived_at']);
        });
        Schema::table('classes', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('class_teacher_id');
            $table->dropColumn(['sort_order', 'archived_at']);
        });
        Schema::table('academic_sessions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('closed_by');
            $table->dropColumn(['closed_at', 'archived_at']);
        });
    }
};

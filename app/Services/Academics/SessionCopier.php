<?php

namespace App\Services\Academics;

use App\Models\AcademicSession;
use App\Models\MadrasaClass;
use App\Models\StudentSection;
use App\Models\Subject;
use App\Models\User;
use App\Tenancy\PlatformDatabase;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Prepares the next session: the same classes, sections and subjects, without
 * students. A class that is already there is left as it is, so doing it twice
 * adds nothing twice.
 */
class SessionCopier
{
    public function __construct(
        private readonly TeacherAssignments $teachers,
        private readonly SectionSubjects $sections,
        private readonly AcademicLog $log,
    ) {}

    /**
     * @param  list<int>  $classIds
     * @param  array{sections: bool, subjects: bool, teachers: bool}  $with
     * @return array{classes: int, sections: int, subjects: int, skipped: int}
     */
    public function copy(AcademicSession $from, AcademicSession $to, array $classIds, array $with, User $by): array
    {
        if ($from->is($to)) {
            throw ValidationException::withMessages(['from_session_id' => __('Choose another session to copy from.')]);
        }
        if (! $to->is_active || $to->closed_at !== null || $to->archived_at !== null) {
            throw ValidationException::withMessages(['session' => __('Only an active session can be prepared.')]);
        }

        return DB::transaction(function () use ($from, $to, $classIds, $with, $by): array {
            PlatformDatabase::table('tenants')->where('id', $to->tenant_id)->lockForUpdate()->first();
            $classes = $this->classesOf($from)->whereKey($classIds)->orderBy('id')->get();
            $done = ['classes' => 0, 'sections' => 0, 'subjects' => 0, 'skipped' => 0];

            /** @var Collection<int, MadrasaClass> $copies The old class id => the new class. */
            $copies = collect();
            foreach ($classes as $class) {
                if ($this->existing($class, $to) !== null) {
                    $done['skipped']++;

                    continue;
                }
                $copies->put($class->id, $this->copyClass($class, $to, $with['teachers']));
                $done['classes']++;
            }

            /** @var array<int, int> $sections The old section id => the new one. */
            $sections = [];
            if ($with['sections']) {
                foreach (StudentSection::query()->whereIn('class_id', $copies->keys())->whereNull('archived_at')->where('is_active', true)->orderBy('id')->get() as $section) {
                    $copy = $section->replicate(['archived_at', ...($with['teachers'] ? [] : ['teacher_id', 'assistant_teacher_id'])]);
                    $copy->class_id = $copies[$section->class_id]->id;
                    $copy->save();
                    $sections[$section->id] = $copy->id;
                    $done['sections']++;
                }
            }
            if ($with['subjects']) {
                $subjects = $this->copySubjects($copies, $with['teachers']);
                $this->sections->copy($sections, $subjects, $with['teachers']);
                $done['subjects'] = count($subjects);
            }
            $copies->each(fn (MadrasaClass $class) => $this->teachers->sync($class, $by));

            $this->log->record('prepared', $to, $by, ['from' => $from->name, ...$done]);

            return $done;
        });
    }

    /** @return Builder<MadrasaClass> */
    public function classesOf(AcademicSession $session): Builder
    {
        return MadrasaClass::query()->where(fn (Builder $query) => $query->where('academic_session_id', $session->id)
            ->orWhereHas('academicSessions', fn (Builder $other) => $other->whereKey($session->id)));
    }

    /** The class of the same name and branch in the other session. */
    public function existing(MadrasaClass $class, AcademicSession $session): ?MadrasaClass
    {
        return $this->classesOf($session)->where('name', $class->name)
            ->where(fn (Builder $query) => $class->branch_id === null ? $query->whereNull('branch_id') : $query->where('branch_id', $class->branch_id))
            ->first();
    }

    private function copyClass(MadrasaClass $class, AcademicSession $to, bool $teachers): MadrasaClass
    {
        $copy = $class->replicate(['archived_at', 'is_demo', ...($teachers ? [] : ['class_teacher_id'])]);
        $copy->academic_session_id = $to->id;
        $copy->session = $to->name;
        $copy->is_active = true;
        // A code is used once in a session.
        if ($copy->code !== null && MadrasaClass::query()->where('academic_session_id', $to->id)->where('code', $copy->code)->exists()) {
            $copy->code = null;
        }
        $copy->save();
        DB::table('class_academic_session')->insertOrIgnore([
            'tenant_id' => $to->tenant_id, 'class_id' => $copy->id, 'academic_session_id' => $to->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($teachers) {
            $extra = DB::table('teacher_class')->where('tenant_id', $class->tenant_id)->where('class_id', $class->id)
                ->whereNull('course_id')->where('is_automatic', false)->distinct()->pluck('user_id');
            $members = $this->teachers->members()->whereIn('users.id', $extra)->pluck('users.id');
            $this->teachers->setExtraTeachers($copy, array_values($members->map(intval(...))->all()));
        }

        return $copy;
    }

    /**
     * @param  Collection<int, MadrasaClass>  $copies
     * @return array<int, int> The old subject id => the new one.
     */
    private function copySubjects(Collection $copies, bool $teachers): array
    {
        $done = [];
        $shared = DB::table('class_subject')->whereIn('class_id', $copies->keys())->get(['class_id', 'subject_id']);
        $subjects = Subject::query()->active()
            ->where(fn (Builder $query) => $query->whereIn('class_id', $copies->keys())->orWhereIn('id', $shared->pluck('subject_id')))
            ->orderBy('id')->get();

        foreach ($subjects as $subject) {
            // Every copied class that taught it, the subject's own class first.
            $classIds = collect([$subject->class_id])->merge($shared->where('subject_id', $subject->id)->pluck('class_id'))
                ->map(intval(...))->unique()->filter(fn (int $id): bool => $copies->has($id))
                ->map(fn (int $id): int => $copies[$id]->id)->values();

            $copy = $subject->replicate(['archived_at', 'is_demo', ...($teachers ? [] : ['teacher_id'])]);
            $copy->class_id = (int) $classIds->first();
            $copy->save();
            $done[$subject->id] = $copy->id;
            foreach ($classIds as $classId) {
                DB::table('class_subject')->insertOrIgnore([
                    'tenant_id' => $subject->tenant_id, 'class_id' => $classId, 'subject_id' => $copy->id, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            if ($teachers) {
                $teacherIds = DB::table('teacher_subject')->where('tenant_id', $subject->tenant_id)->where('subject_id', $subject->id)->pluck('teacher_id');
                foreach ($teacherIds as $teacherId) {
                    DB::table('teacher_subject')->insertOrIgnore([
                        'tenant_id' => $subject->tenant_id, 'teacher_id' => $teacherId, 'subject_id' => $copy->id, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
        }

        return $done;
    }
}

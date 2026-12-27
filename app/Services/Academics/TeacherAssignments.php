<?php

namespace App\Services\Academics;

use App\Models\MadrasaClass;
use App\Models\SectionSubject;
use App\Models\StudentSection;
use App\Models\Subject;
use App\Models\TeacherAssignment;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\PlatformDatabase;
use App\Tenancy\TenantContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Teachers are named on the class, its sections and its subjects. This keeps
 * two things true to those names: the right to open the class (teacher_class)
 * and the history of who had which role.
 */
class TeacherAssignments
{
    public function __construct(private readonly TenantContext $context) {}

    /** Call after the teachers of a class, or of its sections or subjects, may have changed. */
    public function sync(MadrasaClass $class, ?User $by): void
    {
        $roles = $this->roles($class);
        $today = $this->context->today()->toDateString();
        $key = fn (int $user, string $role, ?int $section, ?int $subject): string => implode('|', [$user, $role, $section ?? 0, $subject ?? 0]);
        $wanted = $roles->keyBy(fn (array $role): string => $key($role['user_id'], $role['role'], $role['section_id'], $role['subject_id']));

        $open = TeacherAssignment::query()->where('class_id', $class->id)->whereNull('ended_on')->get()
            ->keyBy(fn (TeacherAssignment $row): string => $key($row->user_id, $row->role, $row->section_id, $row->subject_id));

        foreach ($open->diffKeys($wanted) as $row) {
            $row->update(['ended_on' => $today, 'ended_by' => $by?->id]);
        }
        foreach ($wanted->diffKeys($open) as $role) {
            TeacherAssignment::create([...$role, 'class_id' => $class->id, 'started_on' => $today, 'assigned_by' => $by?->id]);
        }

        // The right to open the class follows the roles.
        $holders = $roles->where('role', '!=', 'teacher')->pluck('user_id')->unique();
        $rows = $this->rights()->where('class_id', $class->id)->whereNull('course_id')->get(['id', 'user_id', 'is_automatic']);
        $this->rights()->whereIn('id', $rows->filter(fn (object $row): bool => (bool) $row->is_automatic && ! $holders->contains((int) $row->user_id))->pluck('id'))->delete();
        foreach ($holders->diff($rows->map(fn (object $row): int => (int) $row->user_id)) as $userId) {
            $this->grant((int) $userId, $class->id, automatic: true);
        }
    }

    /** @param iterable<int> $classIds */
    public function syncMany(iterable $classIds, ?User $by): void
    {
        MadrasaClass::query()->whereKey(collect($classIds)->unique()->values()->all())->get()
            ->each(fn (MadrasaClass $class) => $this->sync($class, $by));
    }

    /**
     * The teachers who may open a class without a role in it. Rights that come
     * with a role stay as they are.
     *
     * @param  list<int>  $teacherIds
     */
    public function setExtraTeachers(MadrasaClass $class, array $teacherIds): void
    {
        $rows = $this->rights()->where('class_id', $class->id)->whereNull('course_id')->get(['id', 'user_id', 'is_automatic']);

        $this->rights()->whereIn('id', $rows->filter(fn (object $row): bool => ! $row->is_automatic && ! in_array((int) $row->user_id, $teacherIds, true))->pluck('id'))->delete();
        foreach (array_diff($teacherIds, $rows->map(fn (object $row): int => (int) $row->user_id)->all()) as $userId) {
            $this->grant($userId, $class->id, automatic: false);
        }
    }

    /** One more teacher who may work in the whole class, whatever roles they have in it. */
    public function addExtraTeacher(MadrasaClass $class, int $teacherId): void
    {
        if (! $this->isExtraTeacher($class, $teacherId)) {
            $this->grant($teacherId, $class->id, automatic: false);
        }
    }

    public function removeExtraTeacher(MadrasaClass $class, int $teacherId, ?User $by): void
    {
        DB::transaction(function () use ($class, $teacherId, $by): void {
            $this->rights()->where('class_id', $class->id)->where('user_id', $teacherId)->whereNull('course_id')->where('is_automatic', false)->delete();
            $this->sync($class, $by);
        });
    }

    public function isExtraTeacher(MadrasaClass $class, int $teacherId): bool
    {
        return $this->rights()->where('class_id', $class->id)->where('user_id', $teacherId)->whereNull('course_id')->where('is_automatic', false)->exists();
    }

    /**
     * The same from the teacher's side: the classes one teacher may open.
     *
     * @param  list<int>  $classIds
     */
    public function setExtraClasses(User $teacher, array $classIds, ?User $by): void
    {
        $rows = $this->rights()->where('user_id', $teacher->id)->whereNull('course_id')->get(['id', 'class_id', 'is_automatic']);
        $before = $rows->map(fn (object $row): int => (int) $row->class_id)->all();

        $this->rights()->whereIn('id', $rows->filter(fn (object $row): bool => ! $row->is_automatic && ! in_array((int) $row->class_id, $classIds, true))->pluck('id'))->delete();
        foreach (array_diff($classIds, $before) as $classId) {
            $this->grant($teacher->id, $classId, automatic: false);
        }
        $this->syncMany([...$before, ...$classIds], $by);
    }

    /**
     * Classes a teacher opens because of a role, which can only be taken away
     * by naming someone else in that role.
     *
     * @return Collection<int, int>
     */
    public function classesByRole(User $teacher): Collection
    {
        return $this->rights()->where('user_id', $teacher->id)->where('is_automatic', true)->pluck('class_id')->map(intval(...));
    }

    /** Someone who leaves the madrasa keeps no role in it. The history stays. */
    public function release(User $teacher, ?User $by): void
    {
        DB::transaction(function () use ($teacher, $by): void {
            $classIds = TeacherAssignment::query()->where('user_id', $teacher->id)->whereNull('ended_on')->pluck('class_id')
                ->merge($this->rights()->where('user_id', $teacher->id)->pluck('class_id'))
                ->merge(MadrasaClass::query()->where('class_teacher_id', $teacher->id)->pluck('id'))
                ->map(intval(...))->unique();

            MadrasaClass::query()->where('class_teacher_id', $teacher->id)->update(['class_teacher_id' => null]);
            StudentSection::query()->where('teacher_id', $teacher->id)->update(['teacher_id' => null]);
            StudentSection::query()->where('assistant_teacher_id', $teacher->id)->update(['assistant_teacher_id' => null]);
            Subject::query()->where('teacher_id', $teacher->id)->update(['teacher_id' => null]);
            SectionSubject::query()->where('teacher_id', $teacher->id)->where('is_limit', false)->delete();
            SectionSubject::query()->where('teacher_id', $teacher->id)->update(['teacher_id' => null]);
            DB::table('teacher_subject')->where('tenant_id', $this->tenant()->id)->where('teacher_id', $teacher->id)->delete();
            $this->rights()->where('user_id', $teacher->id)->delete();
            $this->syncMany($classIds->all(), $by);
        });
    }

    /**
     * Teachers to choose from. A teacher without a branch may teach anywhere.
     *
     * @return list<array{id: int, name: string, branch_id: int|null}>
     */
    public function options(?int $branchLimit = null): array
    {
        return array_values($this->members()
            ->when($branchLimit !== null, fn (Builder $query) => $query->where('tenant_user.branch_id', $branchLimit))
            ->orderBy('users.name')->get(['users.id', 'users.name', 'tenant_user.branch_id'])
            ->map(fn (object $row): array => ['id' => (int) $row->id, 'name' => (string) $row->name, 'branch_id' => $row->branch_id === null ? null : (int) $row->branch_id])->all());
    }

    /** Why this person cannot be named here, or null when they can. */
    public function refuse(int $userId, ?int $branchId): ?string
    {
        $member = $this->members()->where('users.id', $userId)->first(['tenant_user.branch_id']);

        return match (true) {
            $member === null => (string) __('Choose a teacher who works in this madrasa.'),
            $branchId !== null && $member->branch_id !== null && (int) $member->branch_id !== $branchId => (string) __('The selected teacher belongs to another branch.'),
            default => null,
        };
    }

    /** People who teach here and whose access is not stopped. */
    public function members(): Builder
    {
        return PlatformDatabase::table('tenant_user')
            ->join('users', 'users.id', '=', 'tenant_user.user_id')
            ->where('tenant_user.tenant_id', $this->tenant()->id)
            ->whereNull('tenant_user.suspended_at')
            ->whereIn('tenant_user.role', [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER]);
    }

    /**
     * Everyone with a role in the class now. A class that is switched off has none.
     *
     * @return Collection<int, array{user_id: int, role: string, section_id: int|null, subject_id: int|null}>
     */
    private function roles(MadrasaClass $class): Collection
    {
        if (! $class->is_active) {
            return collect();
        }

        $roles = [];
        $add = function (?int $userId, string $role, ?int $sectionId = null, ?int $subjectId = null) use (&$roles): void {
            if ($userId !== null) {
                $roles[] = ['user_id' => $userId, 'role' => $role, 'section_id' => $sectionId, 'subject_id' => $subjectId];
            }
        };

        $add($class->class_teacher_id, 'class_teacher');
        $sections = StudentSection::query()->where('class_id', $class->id)->where('is_active', true)->get();
        foreach ($sections as $section) {
            $add($section->teacher_id, 'section_teacher', $section->id);
            $add($section->assistant_teacher_id, 'assistant_teacher', $section->id);
        }
        $links = SectionSubject::query()->whereIn('section_id', $sections->modelKeys())->get()->groupBy('subject_id');
        foreach (Subject::query()->active()->taughtTo($class->id, null, anySection: true)->get() as $subject) {
            $own = $links->get($subject->id, collect())->keyBy('section_id');
            // Only where sections differ is the subject given section by section.
            if ($own->isEmpty()) {
                $add($subject->teacher_id, 'subject_teacher', null, $subject->id);
            }
            $limited = $own->contains('is_limit', true);
            foreach ($own->isEmpty() ? [] : $sections as $section) {
                if (! $limited || $own->get($section->id)?->is_limit) {
                    $add($own->get($section->id)->teacher_id ?? $subject->teacher_id, 'subject_teacher', $section->id, $subject->id);
                }
            }
        }
        foreach ($this->rights()->where('class_id', $class->id)->where('is_automatic', false)->distinct()->pluck('user_id') as $userId) {
            $add((int) $userId, 'teacher');
        }

        return collect($roles);
    }

    private function grant(int $userId, int $classId, bool $automatic): void
    {
        DB::table('teacher_class')->insert([
            'tenant_id' => $this->tenant()->id,
            'user_id' => $userId,
            'class_id' => $classId,
            'course_id' => null,
            'is_automatic' => $automatic,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function rights(): Builder
    {
        return DB::table('teacher_class')->where('tenant_id', $this->tenant()->id);
    }

    private function tenant(): Tenant
    {
        return $this->context->current() ?? throw new RuntimeException('A madrasa must be active.');
    }
}

<?php

namespace App\Support;

use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentSection;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\PlatformDatabase;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The classes a person may work in: all of them for the owner and admins, a
 * branch admin's own branch, and a teacher's assigned classes.
 */
class ClassAccess
{
    public function __construct(private readonly StudentAccess $students) {}

    /** @return Builder<MadrasaClass> */
    public function query(User $user): Builder
    {
        $query = MadrasaClass::query();

        if ($user->isMadrasaAdmin()) {
            return $query;
        }

        $role = $this->role($user);
        $branchId = $this->students->branchLimit($user);

        if ($role === Tenant::ROLE_BRANCH_ADMIN) {
            return $query->where('classes.branch_id', $branchId ?? 0);
        }

        if (! in_array($role, [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER], true)) {
            return $query->whereRaw('1 = 0');
        }

        // The same assignments that decide which students a teacher sees.
        $tenantId = app(TenantContext::class)->current()?->getKey();
        $assigned = DB::table('teacher_class')->where('tenant_id', $tenantId)->where('user_id', $user->id)->select('class_id')
            ->union(DB::table('timetable_slots')->where('tenant_id', $tenantId)->where('teacher_id', $user->id)->select('class_id'))
            ->union(DB::table('courses')->where('tenant_id', $tenantId)->where('teacher_id', $user->id)->select('class_id'));

        return $query->whereIn('classes.id', $assigned)
            ->when($branchId !== null, fn (Builder $class) => $class->where('classes.branch_id', $branchId));
    }

    public function allows(User $user, int $classId): bool
    {
        return $this->query($user)->whereKey($classId)->exists();
    }

    /**
     * Active classes with their sections and subjects, for a form.
     *
     * @return list<array{id: int, name: string, sections: list<array{id: int, name: string}>, subjects: list<array{id: int, name: string}>}>
     */
    public function options(User $user): array
    {
        $classes = $this->query($user)->active()->orderBy('name')->get(['id', 'name']);
        $ids = $classes->pluck('id');
        $sections = StudentSection::query()->whereIn('class_id', $ids)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'class_id']);
        $shared = DB::table('class_subject')->whereIn('class_id', $ids)->get(['class_id', 'subject_id']);
        $subjects = Subject::query()->active()
            ->where(fn (Builder $query) => $query->whereIn('class_id', $ids)->orWhereIn('id', $shared->pluck('subject_id')))
            ->orderBy('name')->get(['id', 'name', 'class_id']);
        $option = fn (StudentSection|Subject $item): array => ['id' => (int) $item->getKey(), 'name' => (string) $item->getAttribute('name')];

        return array_values($classes->map(fn (MadrasaClass $class): array => [
            'id' => $class->id,
            'name' => $class->name,
            'sections' => array_values($sections->where('class_id', $class->id)->map($option)->all()),
            'subjects' => array_values($subjects
                ->filter(fn (Subject $subject): bool => $subject->class_id === $class->id
                    || $shared->contains(fn ($row): bool => (int) $row->class_id === $class->id && (int) $row->subject_id === $subject->id))
                ->map($option)->all()),
        ])->all());
    }

    /**
     * Active students of a class whom the user may see, to pick one in a form.
     *
     * @return list<array{id: int, name: string, number: string|null, hasParent: bool}>
     */
    public function students(User $user, int $classId): array
    {
        return array_values($this->students->scopeStudents($user)
            ->where('students.class_id', $classId)->where('students.status', 'active')
            ->withExists(['guardians as has_parent' => fn ($query) => $query->withAccount()])
            ->orderBy('students.name')->get()
            ->map(fn (Student $student): array => [
                'id' => (int) $student->id,
                'name' => (string) $student->name,
                'number' => $student->admission_number,
                'hasParent' => (bool) $student->getAttribute('has_parent'),
            ])->all());
    }

    /**
     * Active subjects taught in a class.
     *
     * @return Builder<Subject>
     */
    public function subjects(int $classId): Builder
    {
        return Subject::query()->active()
            ->where(fn (Builder $query) => $query->where('class_id', $classId)
                ->orWhereIn('id', DB::table('class_subject')->where('class_id', $classId)->select('subject_id')))
            ->orderBy('name');
    }

    /** @return Builder<StudentSection> */
    public function sections(int $classId): Builder
    {
        return StudentSection::query()->where('class_id', $classId)->where('is_active', true)->orderBy('name');
    }

    private function role(User $user): ?string
    {
        $tenantId = app(TenantContext::class)->current()?->getKey();

        return $tenantId === null ? null : PlatformDatabase::table('tenant_user')
            ->where('tenant_id', $tenantId)->where('user_id', $user->id)->value('role');
    }
}

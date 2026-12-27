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
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * The classes a person may work in: all of them for the owner and admins, a
 * branch admin's own branch, and a teacher's assigned classes.
 */
class ClassAccess
{
    public function __construct(private readonly StudentAccess $students, private readonly TeacherScope $teaching) {}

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
        return $query->whereIn('classes.id', $this->teaching->lessons($user)->pluck('class')->unique()->all())
            ->when($branchId !== null, fn (Builder $class) => $class->where('classes.branch_id', $branchId));
    }

    public function allows(User $user, int $classId): bool
    {
        return $this->query($user)->whereKey($classId)->exists();
    }

    /** Is this person a teacher here, who works only where they were given something to teach? */
    public function isTeacher(User $user): bool
    {
        return ! $user->isMadrasaAdmin() && in_array($this->role($user), [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER], true);
    }

    /**
     * The sections a teacher is held to, for each class where they do not have
     * the whole class. Empty for the office.
     *
     * @return array<int, list<int>>
     */
    public function sectionLimits(User $user): array
    {
        return $this->isTeacher($user) ? $this->teaching->sectionLimits($user) : [];
    }

    /**
     * May they set work for this section, in this subject? No section means the
     * whole class. The office may wherever it may open the class.
     */
    public function mayTeach(User $user, int $classId, ?int $sectionId, ?int $subjectId): bool
    {
        return $this->allows($user, $classId)
            && (! $this->isTeacher($user) || $this->teaching->covers($user, $classId, $sectionId, $subjectId));
    }

    /**
     * Records with a class and a section that this person may read: those of the
     * whole class, and of the sections they teach.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function scopeWork(Builder $query, User $user): Builder
    {
        $table = $query->getModel()->getTable();
        $query->whereIn("{$table}.class_id", $this->query($user)->select('classes.id'));

        foreach ($this->sectionLimits($user) as $classId => $sectionIds) {
            $query->where(fn (Builder $work) => $work->where("{$table}.class_id", '!=', $classId)
                ->orWhereNull("{$table}.section_id")->orWhereIn("{$table}.section_id", $sectionIds));
        }

        return $query;
    }

    /**
     * Active classes with their sections and subjects, for a form. A teacher
     * gets what they teach. "whole" says whether work may be for the whole class,
     * and "sections" of a subject which sections it is for; null is all of them.
     *
     * @return list<array{id: int, name: string, whole: bool, sections: list<array{id: int, name: string}>, subjects: list<array{id: int, name: string, sections: list<int>|null}>}>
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
        $limits = Subject::sectionsByClass($ids->all());
        $lessons = $this->isTeacher($user) ? $this->teaching->lessons($user)->groupBy('class') : null;

        return array_values($classes->map(function (MadrasaClass $class) use ($sections, $subjects, $shared, $limits, $lessons): array {
            $mine = $lessons?->get($class->id, collect());
            $whole = $mine === null || $mine->contains(fn (array $lesson): bool => $lesson['section'] === null);
            $places = $sections->where('class_id', $class->id)
                ->filter(fn (StudentSection $section): bool => $whole || $mine->contains(fn (array $lesson): bool => $lesson['section'] === $section->id));

            $taught = [];
            foreach ($subjects as $subject) {
                if ($subject->class_id !== $class->id && ! $shared->contains(fn ($row): bool => (int) $row->class_id === $class->id && (int) $row->subject_id === $subject->id)) {
                    continue;
                }
                $where = $limits[$class->id][$subject->id] ?? null;
                if ($mine !== null) {
                    $own = $mine->filter(fn (array $lesson): bool => $lesson['subject'] === null || $lesson['subject'] === $subject->id);
                    if ($own->isEmpty()) {
                        continue;
                    }
                    if (! $own->contains(fn (array $lesson): bool => $lesson['section'] === null)) {
                        $ownSections = array_values($own->pluck('section')->unique()->all());
                        $where = $where === null ? $ownSections : array_values(array_intersect($where, $ownSections));
                    }
                }
                if ($where !== []) {
                    $taught[] = ['id' => $subject->id, 'name' => $subject->name, 'sections' => $where];
                }
            }

            return [
                'id' => $class->id,
                'name' => $class->name,
                'whole' => $whole,
                'sections' => array_values($places->map(fn (StudentSection $section): array => ['id' => $section->id, 'name' => $section->name])->all()),
                'subjects' => $taught,
            ];
        })->all());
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
     * Active subjects taught in a class, or in one section of it.
     *
     * @return Builder<Subject>
     */
    public function subjects(int $classId, ?int $sectionId = null): Builder
    {
        return Subject::query()->active()->taughtTo($classId, $sectionId, anySection: $sectionId === null)->orderBy('name');
    }

    /**
     * The sections of a class, or only those a teacher may work in.
     *
     * @return Builder<StudentSection>
     */
    public function sections(int $classId, ?User $for = null): Builder
    {
        $limits = $for === null ? [] : $this->sectionLimits($for);

        return StudentSection::query()->where('class_id', $classId)->where('is_active', true)
            ->when(isset($limits[$classId]), fn (Builder $query) => $query->whereKey($limits[$classId]))
            ->orderBy('name');
    }

    private function role(User $user): ?string
    {
        $tenantId = app(TenantContext::class)->current()?->getKey();

        return $tenantId === null ? null : PlatformDatabase::table('tenant_user')
            ->where('tenant_id', $tenantId)->where('user_id', $user->id)->value('role');
    }
}

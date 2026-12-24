<?php

namespace App\Services\Academics;

use App\Models\AcademicActivity;
use App\Models\AcademicSession;
use App\Models\AdmissionDepartment;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentSection;
use App\Models\Subject;
use App\Models\User;
use App\Support\StudentAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The numbers of the academic dashboard. Everything is counted from the
 * records at the moment of the request, within what the user may see.
 */
class AcademicFigures
{
    /** From this share of its seats a place counts as nearly full. */
    public const NEARLY_FULL = 0.9;

    public function __construct(
        private readonly StudentAccess $access,
        private readonly EnrollmentLists $lists,
        private readonly AcademicOptions $options,
    ) {}

    /**
     * @param  array{academic_session_id: string, department_id: string, branch_id: string}  $filters
     * @return array<string, mixed>
     */
    public function dashboard(User $user, array $filters): array
    {
        $classes = $this->classes($user, $filters)->active()->with(['department', 'classTeacher:id,name'])->orderBy('sort_order')->orderBy('name')->get();
        $sections = StudentSection::query()->where('is_active', true)->whereIn('class_id', $classes->modelKeys())
            ->orderBy('sort_order')->orderBy('name')->get();
        $places = $this->places($user, $filters);
        $byClass = (clone $places)->selectRaw('class_id, count(distinct student_id) as total')->groupBy('class_id')->pluck('total', 'class_id');
        $bySection = (clone $places)->whereNotNull('section_id')->selectRaw('section_id, count(distinct student_id) as total')->groupBy('section_id')->pluck('total', 'section_id');
        $names = $classes->pluck('name', 'id');

        $classRows = $classes->map(fn (MadrasaClass $class): array => [
            'id' => $class->id,
            'name' => $class->name,
            'department' => $class->department?->localName(),
            'students' => (int) ($byClass[$class->id] ?? 0),
            'capacity' => $class->capacity,
            'sections' => $sections->where('class_id', $class->id)->count(),
        ])->values();
        $sectionRows = $sections->map(fn (StudentSection $section): array => [
            'id' => $section->id,
            'name' => $section->name,
            'class' => (string) $names[$section->class_id],
            'students' => (int) ($bySection[$section->id] ?? 0),
            'capacity' => $section->capacity,
        ])->values();
        $taught = Subject::idsByClass($classes->modelKeys());
        $departments = AdmissionDepartment::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get();

        return [
            'totals' => [
                'sessions' => AcademicSession::query()->whereNull('archived_at')->count(),
                'current_session' => AcademicSession::query()->current()->value('name'),
                'departments' => $departments->count(),
                'classes' => $classes->count(),
                'sections' => $sections->count(),
                'subjects' => $this->subjects($classes->modelKeys())->count(),
                'students' => (clone $places)->distinct()->count('student_id'),
                'pending' => $this->lists->pending($user, ['branch_id' => $filters['branch_id'], 'department_id' => $filters['department_id']])->count(),
                'unplaced' => $this->lists->unplaced($user, ['branch_id' => $filters['branch_id']])->count(),
            ],
            'attention' => [
                'classes_without_teacher' => $classes->whereNull('class_teacher_id')->map(fn (MadrasaClass $class): array => ['id' => $class->id, 'name' => $class->name])->values(),
                'sections_without_teacher' => $sections->whereNull('teacher_id')->map(fn (StudentSection $section): array => ['id' => $section->id, 'name' => "{$names[$section->class_id]} · {$section->name}"])->values(),
                'sections_nearly_full' => $sectionRows->filter(fn (array $row): bool => $row['capacity'] !== null && $row['students'] >= $row['capacity'] * self::NEARLY_FULL)
                    ->sortByDesc(fn (array $row): float => $row['students'] / max(1, (int) $row['capacity']))->values(),
                'subjects_without_teacher' => $this->subjects($classes->modelKeys())->whereNull('teacher_id')->count(),
                'classes_without_subjects' => $classes->reject(fn (MadrasaClass $class): bool => $taught->has($class->id))
                    ->map(fn (MadrasaClass $class): array => ['id' => $class->id, 'name' => $class->name])->values(),
            ],
            'classes' => $classRows,
            'sections' => $sectionRows,
            'departments' => $departments->map(fn (AdmissionDepartment $department): array => [
                'id' => $department->id,
                'name' => $department->localName(),
                'classes' => $classes->where('department_id', $department->id)->count(),
                'students' => (int) $classRows->whereIn('id', $classes->where('department_id', $department->id)->modelKeys())->sum('students'),
            ])->values(),
            'sessions' => $user->isMadrasaAdmin() ? $this->sessions() : [],
            'activities' => $this->activities($user),
        ];
    }

    /**
     * @param  array{academic_session_id?: string, department_id?: string, branch_id?: string}  $filters
     * @return Builder<MadrasaClass>
     */
    public function classes(User $user, array $filters): Builder
    {
        $branchId = $this->access->branchLimit($user);
        $session = ($filters['academic_session_id'] ?? '') === '' ? null : $this->options->session((int) $filters['academic_session_id']);

        return MadrasaClass::query()
            ->when($branchId !== null, fn (Builder $query) => $query->where('classes.branch_id', $branchId))
            ->when(($filters['branch_id'] ?? '') !== '', fn (Builder $query) => $query->where('classes.branch_id', $filters['branch_id'] ?? ''))
            ->when(($filters['department_id'] ?? '') !== '', fn (Builder $query) => $query->where('classes.department_id', $filters['department_id'] ?? ''))
            ->when(($filters['academic_session_id'] ?? '') !== '', fn (Builder $query) => $query->where(fn (Builder $either) => $either
                ->where('classes.academic_session_id', $session->id ?? 0)
                ->orWhereHas('academicSessions', fn (Builder $other) => $other->whereKey($session->id ?? 0))
                ->orWhere(fn (Builder $old) => $old->whereNull('classes.academic_session_id')->whereIn('classes.session', [$session?->name, $session?->code]))));
    }

    /**
     * Places in use by active students.
     *
     * @param  array{academic_session_id?: string, department_id?: string, branch_id?: string}  $filters
     * @return Builder<StudentEnrollment>
     */
    public function places(User $user, array $filters): Builder
    {
        return $this->lists->places($user, $filters)->active()
            ->whereIn('student_enrollments.student_id', Student::query()->active()->select('id'));
    }

    /**
     * Active subjects taught in these classes.
     *
     * @param  array<int, int>  $classIds
     * @return Builder<Subject>
     */
    public function subjects(array $classIds): Builder
    {
        return Subject::query()->active()->where(fn (Builder $query) => $query->whereIn('class_id', $classIds)
            ->orWhereIn('id', DB::table('class_subject')->whereIn('class_id', $classIds)->select('subject_id')));
    }

    /** @return array<int, array<string, mixed>> */
    private function sessions(): array
    {
        return AcademicSession::query()->whereNull('archived_at')
            ->withCount(['classes', 'enrollments as places' => fn (Builder $query) => $query->where('status', 'active')->whereHas('student')])
            ->orderByDesc('is_current')->orderByDesc('starts_at')->orderByDesc('id')->limit(5)->get()
            ->map(fn (AcademicSession $session): array => [
                'id' => $session->id,
                'name' => $session->name,
                'status' => $session->operationalStatus(),
                'is_current' => $session->is_current,
                'starts_at' => $session->starts_at?->toDateString(),
                'ends_at' => $session->ends_at?->toDateString(),
                'classes' => (int) $session->getAttribute('classes_count'),
                'students' => (int) $session->getAttribute('places'),
            ])->all();
    }

    /** @return Collection<int, array<string, mixed>> */
    private function activities(User $user): Collection
    {
        $branchId = $this->access->branchLimit($user);

        return AcademicActivity::query()->with('user:id,name')
            ->when($branchId !== null, fn (Builder $query) => $query->where('branch_id', $branchId))
            ->latest('id')->limit(12)->get()->map(AcademicPresenter::activity(...))->toBase();
    }
}

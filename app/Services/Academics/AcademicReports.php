<?php

namespace App\Services\Academics;

use App\Models\AcademicSession;
use App\Models\AdmissionDepartment;
use App\Models\MadrasaClass;
use App\Models\StudentEnrollment;
use App\Models\StudentPlacement;
use App\Models\StudentSection;
use App\Models\Subject;
use App\Models\TeacherAssignment;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * The academic reports. A report is a list of columns and a query, so the
 * page, the spreadsheet and the printed sheet always show the same rows.
 *
 * @phpstan-type Filters array{academic_session_id: string, department_id: string, branch_id: string, class_id: string, section_id: string, teacher_id: string, search: string}
 * @phpstan-type Column array{label: string, type: 'text'|'number'|'date'}
 * @phpstan-type Report array{columns: list<Column>, query: Builder<Model>, row: \Closure(Model): list<string|int|null>}
 */
class AcademicReports
{
    public const REPORTS = ['sessions', 'departments', 'classes', 'sections', 'students', 'subjects', 'teachers', 'capacity', 'promotions', 'history'];

    /** Reports about the whole madrasa, which a branch admin does not get. */
    public const WHOLE_MADRASA = ['sessions'];

    public function __construct(private readonly AcademicFigures $figures, private readonly EnrollmentLists $lists) {}

    /** @return list<string> */
    public static function for(User $user): array
    {
        return array_values($user->isMadrasaAdmin() ? self::REPORTS : array_diff(self::REPORTS, self::WHOLE_MADRASA));
    }

    /**
     * @param  Filters  $filters
     * @return array{columns: list<Column>, rows: LengthAwarePaginator<int, list<string|int|null>>}
     */
    public function page(User $user, string $report, array $filters, Request $request): array
    {
        $source = $this->source($user, $report, $filters);

        return [
            'columns' => $source['columns'],
            'rows' => $source['query']->paginate(50)->withQueryString()->through($source['row']),
        ];
    }

    /**
     * @param  Filters  $filters
     * @return array{columns: list<Column>, rows: \Generator<int, list<string|int|null>>}
     */
    public function all(User $user, string $report, array $filters): array
    {
        $source = $this->source($user, $report, $filters);

        return ['columns' => $source['columns'], 'rows' => (function () use ($source) {
            foreach ($source['query']->lazy(500) as $record) {
                yield $source['row']($record);
            }
        })()];
    }

    /**
     * @param  Filters  $filters
     * @return array{columns: list<Column>, rows: list<list<string|int|null>>, left: int}
     */
    public function first(User $user, string $report, array $filters, int $limit): array
    {
        $source = $this->source($user, $report, $filters);
        $total = $source['query']->toBase()->getCountForPagination();

        return [
            'columns' => $source['columns'],
            'rows' => array_values($source['query']->limit($limit)->get()->map($source['row'])->all()),
            'left' => max(0, $total - $limit),
        ];
    }

    /**
     * @param  Filters  $filters
     * @return Report
     */
    private function source(User $user, string $report, array $filters): array
    {
        $source = match ($report) {
            'sessions' => $this->sessions(),
            'departments' => $this->departments($user, $filters),
            'classes' => $this->classes($user, $filters),
            'sections' => $this->sections($user, $filters, onlyLimited: false),
            'capacity' => $this->sections($user, $filters, onlyLimited: true),
            'students' => $this->students($user, $filters),
            'subjects' => $this->subjects($user, $filters),
            'teachers' => $this->teachers($user, $filters),
            'promotions' => $this->placements($user, $filters, ['promoted', 'repeated', 'completed']),
            default => $this->placements($user, $filters, StudentPlacement::KINDS),
        };

        /** @var Report $source */
        return $source;
    }

    /** @return array<string, mixed> */
    private function sessions(): array
    {
        return [
            'columns' => $this->columns([[__('Session')], [__('Code')], [__('Starts'), 'date'], [__('Ends'), 'date'], [__('Status')], [__('Classes'), 'number'], [__('Students now'), 'number'], [__('All places given'), 'number']]),
            'query' => AcademicSession::query()
                ->withCount(['classes', 'enrollments', 'enrollments as open_places' => fn (Builder $query) => $query->where('status', 'active')->whereHas('student')])
                ->orderByDesc('starts_at')->orderByDesc('id'),
            'row' => fn (AcademicSession $session): array => [
                $session->name, $session->code, $session->starts_at?->toDateString(), $session->ends_at?->toDateString(), self::sessionStatus($session->operationalStatus()),
                $this->count($session, 'classes_count'), $this->count($session, 'open_places'), $this->count($session, 'enrollments_count'),
            ],
        ];
    }

    /**
     * @param  Filters  $filters
     * @return array<string, mixed>
     */
    private function departments(User $user, array $filters): array
    {
        $classes = $this->classQuery($user, $filters);
        $classIds = (clone $classes)->pluck('classes.id')->all();
        $departments = (clone $classes)->pluck('department_id', 'classes.id');
        $students = $this->figures->places($user, $this->basics($filters))->selectRaw('class_id, count(distinct student_id) as total')->groupBy('class_id')->pluck('total', 'class_id');
        $sections = StudentSection::query()->where('is_active', true)->whereIn('class_id', $classIds)->selectRaw('class_id, count(*) as total')->groupBy('class_id')->pluck('total', 'class_id');
        $of = fn (AdmissionDepartment $department) => $departments->filter(fn (mixed $id): bool => (int) $id === $department->id)->keys();

        return [
            'columns' => $this->columns([[__('Department')], [__('Code')], [__('Status')], [__('Classes'), 'number'], [__('Sections'), 'number'], [__('Subjects'), 'number'], [__('Students'), 'number']]),
            'query' => AdmissionDepartment::query()->when($filters['department_id'] !== '', fn (Builder $query) => $query->whereKey($filters['department_id']))
                ->when($filters['search'] !== '', fn (Builder $query) => $query->where('name', 'like', $this->like($filters['search'])))
                ->orderBy('sort_order')->orderBy('name')->orderBy('id'),
            'row' => fn (AdmissionDepartment $department): array => [
                $department->localName(), $department->code, $department->getAttribute('is_active') ? __('Active') : __('Inactive'),
                $of($department)->count(), (int) $of($department)->sum(fn (int $id): int => (int) ($sections[$id] ?? 0)),
                $this->figures->subjects($of($department)->all())->count(), (int) $of($department)->sum(fn (int $id): int => (int) ($students[$id] ?? 0)),
            ],
        ];
    }

    /**
     * @param  Filters  $filters
     * @return array<string, mixed>
     */
    private function classes(User $user, array $filters): array
    {
        $students = $this->figures->places($user, $this->basics($filters))->selectRaw('class_id, count(distinct student_id) as total')->groupBy('class_id')->pluck('total', 'class_id');

        return [
            'columns' => $this->columns([[__('Class')], [__('Code')], [__('Session')], [__('Department')], [__('Branch')], [__('Class teacher')], [__('Sections'), 'number'], [__('Subjects'), 'number'], [__('Students'), 'number'], [__('Seats'), 'number'], [__('Status')]]),
            'query' => $this->classQuery($user, $filters)->with(['academicSession:id,name', 'department', 'branch:id,name', 'classTeacher:id,name'])
                ->withCount(['sections' => fn (Builder $query) => $query->where('is_active', true)])
                ->orderBy('sort_order')->orderBy('name')->orderBy('id'),
            'row' => fn (MadrasaClass $class): array => [
                $class->name, $class->code, $class->academicSession->name ?? $class->session, $class->department?->localName(), $class->branch?->name, $class->classTeacher?->name,
                $this->count($class, 'sections_count'), $this->figures->subjects([$class->id])->count(), (int) ($students[$class->id] ?? 0), $class->capacity,
                self::status(AcademicPresenter::status($class)),
            ],
        ];
    }

    /**
     * @param  Filters  $filters
     * @return array<string, mixed>
     */
    private function sections(User $user, array $filters, bool $onlyLimited): array
    {
        $query = StudentSection::query()->whereIn('class_id', $this->classQuery($user, $filters)->select('classes.id'))
            ->when($filters['section_id'] !== '', fn (Builder $query) => $query->whereKey($filters['section_id']))
            ->when($filters['teacher_id'] !== '', fn (Builder $query) => $query->where(fn (Builder $either) => $either
                ->where('teacher_id', $filters['teacher_id'])->orWhere('assistant_teacher_id', $filters['teacher_id'])))
            ->with(['class:id,name,capacity', 'teacher:id,name', 'assistantTeacher:id,name'])
            ->withCount(['students as taken' => fn (Builder $students) => $students->where('status', 'active')])
            ->orderBy('class_id')->orderBy('sort_order')->orderBy('name')->orderBy('id');

        if ($onlyLimited) {
            return [
                'columns' => $this->columns([[__('Class')], [__('Section')], [__('Seats'), 'number'], [__('Students'), 'number'], [__('Free seats'), 'number'], [__('Used %'), 'number']]),
                'query' => $query->where('is_active', true)->whereNotNull('capacity'),
                'row' => fn (StudentSection $section): array => [
                    $section->class?->name, $section->name, $section->capacity, $this->count($section, 'taken'),
                    max(0, (int) $section->capacity - $this->count($section, 'taken')), (int) round($this->count($section, 'taken') / max(1, (int) $section->capacity) * 100),
                ],
            ];
        }

        return [
            'columns' => $this->columns([[__('Class')], [__('Section')], [__('Code')], [__('Section teacher')], [__('Assistant')], [__('Room')], [__('Students'), 'number'], [__('Seats'), 'number'], [__('Status')]]),
            'query' => $query->when($filters['search'] !== '', fn (Builder $match) => $match->where('name', 'like', $this->like($filters['search']))),
            'row' => fn (StudentSection $section): array => [
                $section->class?->name, $section->name, $section->code, $section->teacher?->name, $section->assistantTeacher?->name, $section->room_number,
                $this->count($section, 'taken'), $section->capacity, self::status(AcademicPresenter::status($section)),
            ],
        ];
    }

    /**
     * @param  Filters  $filters
     * @return array<string, mixed>
     */
    private function students(User $user, array $filters): array
    {
        return [
            'columns' => $this->columns([[__('Class')], [__('Section')], [__('Roll number')], [__('Student')], [__('Father’s name')], [__('Session')], [__('Since'), 'date']]),
            'query' => $this->lists->places($user, $filters)->active()->with(['student', 'class:id,name', 'section:id,name', 'academicSession:id,name'])
                ->orderBy('class_id')->orderByRaw('section_id is null')->orderBy('section_id')->orderBy('id'),
            'row' => fn (StudentEnrollment $place): array => [
                $place->class?->name, $place->section?->name, $place->student?->roll_number, $place->student?->name, $place->student?->father_name,
                $place->academicSession->name ?? $place->academic_year, $place->started_at->toDateString(),
            ],
        ];
    }

    /**
     * @param  Filters  $filters
     * @return array<string, mixed>
     */
    private function subjects(User $user, array $filters): array
    {
        $visible = $this->classQuery($user, $filters)->pluck('name', 'classes.id');

        return [
            'columns' => $this->columns([[__('Subject')], [__('Code')], [__('Category')], [__('Classes')], [__('Teacher')], [__('Weekly periods'), 'number'], [__('Kind')], [__('Total marks'), 'number'], [__('Passing marks'), 'number']]),
            'query' => $this->figures->subjects($visible->keys()->map(intval(...))->all())
                ->when($filters['teacher_id'] !== '', fn (Builder $query) => $query->where('teacher_id', $filters['teacher_id']))
                ->when($filters['search'] !== '', fn (Builder $query) => $query->where('name', 'like', $this->like($filters['search'])))
                ->with(['classes:id', 'teacher:id,name'])->orderBy('sort_order')->orderBy('name')->orderBy('id'),
            'row' => fn (Subject $subject): array => [
                $subject->name, $subject->code, $subject->category,
                $visible->only([$subject->class_id, ...$subject->classes->modelKeys()])->implode(', '), $subject->teacher?->name,
                $subject->weekly_periods, $subject->is_compulsory ? __('Compulsory') : __('Optional'), $subject->total_marks, $subject->passing_marks,
            ],
        ];
    }

    /**
     * @param  Filters  $filters
     * @return array<string, mixed>
     */
    private function teachers(User $user, array $filters): array
    {
        return [
            'columns' => $this->columns([[__('Teacher')], [__('Role')], [__('Class')], [__('Section')], [__('Subject')], [__('From'), 'date'], [__('Until'), 'date']]),
            'query' => TeacherAssignment::query()->whereIn('class_id', $this->classQuery($user, $filters)->select('classes.id'))
                ->with(['teacher:id,name', 'class:id,name', 'section:id,name', 'subject:id,name'])
                ->when($filters['teacher_id'] !== '', fn (Builder $query) => $query->where('user_id', $filters['teacher_id']))
                ->when($filters['section_id'] !== '', fn (Builder $query) => $query->where('section_id', $filters['section_id']))
                ->when($filters['search'] !== '', fn (Builder $query) => $query->whereHas('teacher', fn (Builder $teacher) => $teacher->where('name', 'like', $this->like($filters['search']))))
                ->orderByRaw('ended_on is not null')->orderBy('user_id')->orderByDesc('started_on')->orderBy('id'),
            'row' => fn (TeacherAssignment $assignment): array => [
                $assignment->teacher?->name, self::role($assignment->role), $assignment->class?->name, $assignment->section?->name, $assignment->subject?->name,
                $assignment->started_on?->toDateString(), $assignment->ended_on?->toDateString(),
            ],
        ];
    }

    /**
     * @param  Filters  $filters
     * @param  list<string>  $kinds
     * @return array<string, mixed>
     */
    private function placements(User $user, array $filters, array $kinds): array
    {
        return [
            'columns' => $this->columns([[__('Date'), 'date'], [__('Roll number')], [__('Student')], [__('What happened')], [__('From')], [__('To')], [__('Reason')], [__('By')]]),
            'query' => $this->lists->history($user, $filters)->whereIn('kind', $kinds),
            'row' => fn (StudentPlacement $placement): array => [
                $placement->effective_on->toDateString(), $placement->student?->roll_number, $placement->student?->name, self::kind($placement->kind),
                $this->where($placement->fromSession, $placement->fromClass, $placement->fromSection),
                $this->where($placement->toSession, $placement->toClass, $placement->toSection),
                $placement->reason, $placement->creator?->name,
            ],
        ];
    }

    /**
     * @param  Filters  $filters
     * @return Builder<MadrasaClass>
     */
    private function classQuery(User $user, array $filters): Builder
    {
        return $this->figures->classes($user, $this->basics($filters))->whereNull('classes.archived_at')
            ->when($filters['class_id'] !== '', fn (Builder $query) => $query->whereKey($filters['class_id']));
    }

    /**
     * @param  Filters  $filters
     * @return array{academic_session_id: string, department_id: string, branch_id: string}
     */
    private function basics(array $filters): array
    {
        return ['academic_session_id' => $filters['academic_session_id'], 'department_id' => $filters['department_id'], 'branch_id' => $filters['branch_id']];
    }

    private function where(?AcademicSession $session, ?MadrasaClass $class, ?StudentSection $section): string
    {
        return implode(' · ', array_filter([$session?->name, $class?->name, $section?->name]));
    }

    private function count(Model $record, string $attribute): int
    {
        return (int) $record->getAttribute($attribute);
    }

    private function like(string $search): string
    {
        return '%'.addcslashes($search, '%_\\').'%';
    }

    /**
     * @param  list<array{0: string, 1?: 'text'|'number'|'date'}>  $columns
     * @return list<Column>
     */
    private function columns(array $columns): array
    {
        return array_map(fn (array $column): array => ['label' => $column[0], 'type' => $column[1] ?? 'text'], $columns);
    }

    public static function title(string $report): string
    {
        return match ($report) {
            'sessions' => __('Academic sessions'),
            'departments' => __('Departments'),
            'classes' => __('Classes'),
            'sections' => __('Sections'),
            'students' => __('Students by class and section'),
            'subjects' => __('Subjects and their classes'),
            'teachers' => __('Teacher assignments'),
            'capacity' => __('Seats in the sections'),
            'promotions' => __('Promotions'),
            default => __('Enrollment history'),
        };
    }

    private static function status(string $status): string
    {
        return match ($status) {
            'active' => __('Active'), 'archived' => __('Archived'), default => __('Inactive')
        };
    }

    private static function sessionStatus(string $status): string
    {
        return match ($status) {
            'active' => __('Active'), 'upcoming' => __('Upcoming'), 'completed' => __('Closed'), 'archived' => __('Archived'),
            'ended' => __('Ended, not closed'), default => __('Inactive'),
        };
    }

    private static function role(string $role): string
    {
        return match ($role) {
            'class_teacher' => __('Class teacher'), 'section_teacher' => __('Section teacher'), 'assistant_teacher' => __('Assistant teacher'),
            'subject_teacher' => __('Subject teacher'), default => __('Teacher'),
        };
    }

    private static function kind(string $kind): string
    {
        return match ($kind) {
            'enrolled' => __('Placed in a class'), 'promoted' => __('Promoted'), 'repeated' => __('Repeats the class'), 'completed' => __('Finished'),
            'class_transfer' => __('Changed the class'), 'section_transfer' => __('Changed the section'), 're_admitted' => __('Re-admitted'), default => __('Withdrawn'),
        };
    }
}

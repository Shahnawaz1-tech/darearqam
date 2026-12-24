<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentPlacement;
use App\Services\Academics\AcademicOptions;
use App\Services\Academics\AcademicPresenter;
use App\Services\Academics\EnrollmentLists;
use App\Services\Academics\StudentPlacements;
use App\Support\StudentAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Who has a place in which class, who still waits for one, and how it came about. */
class EnrollmentController extends Controller
{
    use ActsInMadrasa;

    private const VIEWS = ['enrolled', 'pending', 'unplaced', 'history'];

    public function __construct(
        private readonly EnrollmentLists $lists,
        private readonly StudentPlacements $placements,
        private readonly StudentAccess $access,
        private readonly AcademicOptions $options,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Student::class);
        $user = $this->user($request);
        $view = in_array($wanted = $this->text($request, 'view', 10), self::VIEWS, true) ? $wanted : 'enrolled';
        $session = $request->query->has('academic_session_id') ? $this->number($request, 'academic_session_id') : (string) $this->options->defaultSession()?->id;
        $filters = [
            'search' => $this->text($request, 'search'),
            'academic_session_id' => $session,
            'department_id' => $this->number($request, 'department_id'),
            'branch_id' => $this->access->branchLimit($user) === null ? $this->number($request, 'branch_id') : '',
            'class_id' => $this->number($request, 'class_id'),
            'section_id' => $this->number($request, 'section_id'),
            'kind' => in_array($kind = $this->text($request, 'kind', 20), StudentPlacement::KINDS, true) ? $kind : '',
        ];

        $rows = match ($view) {
            'enrolled' => $this->lists->enrolled($user, $filters)->paginate(25)->withQueryString()->through($this->enrolledRow(...)),
            'pending' => $this->lists->pending($user, $filters)->paginate(25)->withQueryString()->through($this->waitingRow(...)),
            'unplaced' => $this->lists->unplaced($user, $filters)->paginate(25)->withQueryString()->through($this->waitingRow(...)),
            'history' => $this->lists->history($user, $filters)->paginate(25)->withQueryString()->through(AcademicPresenter::placement(...)),
        };

        return Inertia::render('admin/enrollments', [
            'view' => $view,
            'filters' => $filters,
            'rows' => $rows,
            'counts' => [
                'enrolled' => $this->lists->enrolled($user, ['academic_session_id' => $session])->count(),
                'pending' => $this->lists->pending($user)->count(),
                'unplaced' => $this->lists->unplaced($user)->count(),
            ],
            'classes' => $this->options->classes($user),
            'academicSessions' => $this->options->sessions(),
            'departments' => $this->options->departments(),
            'branches' => $this->options->branches($user),
            'canOverride' => $user->isMadrasaAdmin(),
        ]);
    }

    /** A place for a student of the madrasa who has none. */
    public function place(Request $request, Student $student): RedirectResponse
    {
        Gate::authorize('manageAcademic', $student);
        $this->refuseIf($student->status !== 'active' || $this->placements->active($student) !== null, __('This student already has a place, or is not an active student.'));
        $tenantId = $this->tenant()->id;
        $data = $request->validate([
            'academic_session_id' => ['required', 'integer', Rule::exists('academic_sessions', 'id')->where('tenant_id', $tenantId)->where('is_active', true)],
            'class_id' => ['required', 'integer', Rule::exists('classes', 'id')->where('tenant_id', $tenantId)->where('is_active', true)],
            'section_id' => ['nullable', 'integer', Rule::exists('student_sections', 'id')->where('tenant_id', $tenantId)->where('is_active', true)],
            ...$this->commonRules(),
        ]);
        $this->placements->place(
            $student,
            AcademicSession::query()->findOrFail((int) $data['academic_session_id']),
            (int) $data['class_id'],
            isset($data['section_id']) ? (int) $data['section_id'] : null,
            'enrolled',
            $this->user($request),
            $this->options($data),
        );

        return back()->with('success', __('The student has a place now.'));
    }

    public function section(Request $request, Student $student): RedirectResponse
    {
        Gate::authorize('manageAcademic', $student);
        $data = $request->validate([
            'section_id' => ['required', 'integer', Rule::exists('student_sections', 'id')->where('tenant_id', $this->tenant()->id)->where('is_active', true)],
            ...$this->commonRules(),
        ]);
        $this->placements->changeSection($student, (int) $data['section_id'], $this->user($request), $this->options($data));

        return back()->with('success', __('The student is in the new section.'));
    }

    public function withdraw(Request $request, Student $student): RedirectResponse
    {
        Gate::authorize('manageAcademic', $student);
        $data = $request->validate([...$this->commonRules(), 'reason' => ['required', 'string', 'max:255']]);
        $this->placements->leave($student, 'withdrawn', $this->user($request), $this->options($data));

        return back()->with('success', __('The student is withdrawn. The record and its history are kept.'));
    }

    /** @return array<string, list<mixed>> */
    private function commonRules(): array
    {
        return [
            'effective_on' => ['nullable', 'date', 'before_or_equal:'.$this->today()->toDateString()],
            'reason' => ['nullable', 'string', 'max:255'],
            'capacity_override' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{date: string|null, reason: string|null, override: bool}
     */
    private function options(array $data): array
    {
        return ['date' => $data['effective_on'] ?? null, 'reason' => $data['reason'] ?? null, 'override' => (bool) ($data['capacity_override'] ?? false)];
    }

    /** @return array<string, mixed> */
    private function enrolledRow(StudentEnrollment $enrollment): array
    {
        return [
            'id' => $enrollment->id,
            'student_id' => $enrollment->student_id,
            'student_branch_id' => $enrollment->student?->branch_id,
            'student' => $enrollment->student?->name,
            'father' => $enrollment->student?->father_name,
            'number' => $enrollment->student?->roll_number,
            'student_status' => $enrollment->student?->status,
            'session_id' => $enrollment->academic_session_id,
            'session' => $enrollment->academicSession->name ?? $enrollment->academic_year,
            'class_id' => $enrollment->class_id,
            'class' => $enrollment->class?->name,
            'section_id' => $enrollment->section_id,
            'section' => $enrollment->section?->name,
            'since' => $enrollment->started_at->toDateString(),
        ];
    }

    /** @return array<string, mixed> */
    private function waitingRow(Student $student): array
    {
        $application = $student->admissionApplications->first();

        return [
            'id' => $student->id,
            'student_id' => $student->id,
            'student_branch_id' => $student->branch_id,
            'student' => $student->name,
            'father' => $student->father_name,
            'number' => $student->admission_number,
            'class' => $application?->madrasaClass->name ?? $student->class?->name,
            'department' => $application?->department?->localName(),
            'application_id' => $application?->id,
            'application' => $application?->admission_number,
            'since' => ($application->decided_at ?? $student->created_at)?->toDateString(),
        ];
    }
}

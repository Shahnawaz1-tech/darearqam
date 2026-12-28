<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Attendance\AttendancePages;
use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\RegisterRequest;
use App\Models\Attendance;
use App\Models\AttendanceSubmission;
use App\Models\StaffAttendance;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Attendance\ApprovedLeave;
use App\Services\Attendance\AttendanceReports;
use App\Services\Attendance\AttendanceSettings;
use App\Services\Attendance\Days;
use App\Services\Attendance\MarkingRules;
use App\Services\Attendance\Register;
use App\Services\Attendance\Reminders;
use App\Services\Attendance\SessionClock;
use App\Services\Attendance\Submissions;
use App\Services\AttendanceService;
use App\Support\ClassAccess;
use App\Support\MoneyList;
use App\Support\StudentAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** The registers. The office opens them for students, teachers and staff; a teacher for the own classes. */
class AttendanceController extends Controller
{
    use AttendancePages;

    public function __construct(
        private readonly AttendanceService $service,
        private readonly AttendanceSettings $settings,
        private readonly Register $register,
        private readonly Submissions $submissions,
        private readonly SessionClock $clock,
        private readonly MarkingRules $rules,
        private readonly ClassAccess $classes,
        private readonly StudentAccess $access,
    ) {}

    public function index(Request $request): InertiaResponse
    {
        $tenant = $this->tenant();
        $user = $this->user($request);
        $isOffice = $this->rules->isOffice($user);
        // A branch admin without a branch has nobody to mark.
        abort_if($user->isBranchAdmin() && $this->access->authorizedBranchId($user) === null, 403);

        $view = $this->text($request, 'view', 10);
        $view = $isOffice && in_array($view, ['teachers', 'staff'], true) ? $view : 'students';
        $date = $this->day($request, 'date') ?? $this->clock->today();
        $session = $this->attendanceSession($request);
        $search = $this->text($request, 'search');
        $role = $this->text($request, 'role', 10);
        $role = in_array($role, ['all', 'staff', 'member'], true) ? $role : match ($view) {
            'teachers' => 'staff', 'staff' => 'member', default => 'all'
        };

        $class = $this->number($request, 'class_id') === '' ? null
            : $this->classes->query($user)->whereKey((int) $this->number($request, 'class_id'))->first();
        $sectionId = $class === null || $this->number($request, 'section_id') === '' ? null
            : $this->classes->sections($class->id, $user)->whereKey((int) $this->number($request, 'section_id'))->value('id');
        $own = $class === null ? null : $this->ownSections($user, $class->id);
        if ($sectionId === null && $own !== null && count($own) === 1) {
            // The whole register of the class is not theirs to hand in.
            $sectionId = $own[0];
        }

        $students = $view === 'students' ? $this->register->students($user, $date, $session, $class?->id, $sectionId, $search) : collect();
        $branchId = $this->access->branchLimit($user);
        // The whole page of the office also names its staff; the lists of the two never mix.
        $staff = $isOffice && ($view !== 'students' || $class === null) ? $this->register->staff($tenant, $date, $session, $role, $view === 'students' ? '' : $search, $branchId) : collect();
        $dayOff = $this->clock->dayOff($date, $class->branch_id ?? $branchId);
        $rules = $this->settings->all();
        $day = $view !== 'students' ? ['board' => [], 'day' => []] : $this->submissions->day(
            $class !== null ? collect([$class]) : $this->classes->query($user)->active()->orderBy('sort_order')->orderBy('name')->get(),
            $date, $session, array_column($this->settings->sessions($class?->id, $sectionId), 'key'), $sectionId, $branchId, $this->classes->sectionLimits($user),
        );
        $now = $this->clock->current();

        return Inertia::render('admin/attendance', [
            'view' => $view,
            'students' => $students->values(),
            'limited' => $class === null && $students->count() >= Register::WITHOUT_CLASS,
            'staff' => $staff->values(),
            'studentSummary' => $this->service->summarize($students->pluck('status')),
            'staffSummary' => $this->service->summarize($staff->pluck('status')),
            // Without a class: which registers of this session are still missing.
            'board' => $class === null ? $day['board'] : [],
            // How far each session of the day is, for the class or for all of them.
            'day' => $day['day'],
            'submission' => $class === null ? null : $this->submission($class->id, $sectionId, $date, $session),
            'date' => $date,
            'today' => $this->clock->today(),
            'sessions' => $this->settings->options(),
            'running' => $now !== null && $now['starts'] !== null && $this->clock->state($now) === 'open' ? $now['key'] : null,
            'canSetUp' => Gate::allows('update', Tenant::class),
            'choices' => $this->choices($user),
            'rules' => [
                'closed' => $this->rules->refusal($user, $date, $class->branch_id ?? $branchId),
                'locked' => $class !== null && $this->rules->isLocked($user, $class->id, $sectionId, $date, $session),
                'day_off' => $dayOff,
                'unmarked' => $rules['unmarked'],
                'reason_required' => $rules['reason_required'],
                'bulk_absent' => $isOffice || $rules['bulk_absent'],
                'corrections' => $isOffice || $rules['teacher_corrections'],
                'overdue' => $this->clock->isOverdue($date, $session),
                // Only for today: nobody has to be hurried about an old register.
                'remind' => $isOffice && $date === $this->clock->today() && $dayOff === null,
            ],
            'filters' => [
                'date' => $date, 'session' => $session, 'view' => $view, 'role' => $role, 'search' => $search,
                'class_id' => (string) $class?->id, 'section_id' => (string) $sectionId,
                // These two only shorten the list of classes.
                'year' => $this->number($request, 'year'), 'department' => $this->number($request, 'department'),
            ],
            'base' => $this->base($request),
        ]);
    }

    public function store(RegisterRequest $request): RedirectResponse
    {
        $tenant = $this->tenant();
        $user = $this->user($request);
        $data = $request->validated();
        $date = $data['date'];
        $session = $request->attendanceSession();
        $visible = $this->access->scopeStudents($user)->whereKey($request->students()->modelKeys())->get()->keyBy('id');

        $entries = [];
        foreach ($data['attendance'] ?? [] as $entry) {
            $student = $visible->get($entry['student_id']);
            abort_if($student === null, 404);
            Gate::authorize('manageAttendance', $student);
            $this->refuseIf($this->rules->isLocked($user, (int) $student->class_id, $student->section_id, $date, $session),
                __('This register has been handed in. Ask for a correction to change it.'));
            $entries[] = [...$entry, 'section_id' => $student->section_id, 'status' => $entry['status'] ?? null];
        }
        $class = $request->boolean('submit') ? $this->classes->query($user)->findOrFail((int) $data['class_id']) : null;
        $own = $class === null ? null : $this->ownSections($user, $class->id);
        if ($own !== null && ! in_array((int) ($data['section_id'] ?? 0), $own, true)) {
            throw ValidationException::withMessages(['submit' => __('Choose your section first. You hand in the register of that section.')]);
        }
        // The office of a branch, and a teacher, act inside one branch; the holidays of that branch count.
        $this->rules->check($user, $date, $class->branch_id ?? $visible->first()?->branch_id);
        $this->rules->checkReason(Attendance::class, 'student_id', $entries, $date, $session, $data['reason'] ?? null);

        $submission = DB::transaction(function () use ($tenant, $user, $date, $session, $entries, $data, $class, $request): ?AttendanceSubmission {
            $this->service->saveStudentAttendance($tenant, $date, $session, $entries, $user->id, ['reason' => $data['reason'] ?? null]);

            return $class === null ? null : $this->submissions->submit($tenant, $user, $class, isset($data['section_id']) ? (int) $data['section_id'] : null,
                $date, $session, $request->boolean('confirm_unmarked'));
        });

        return back()->with('success', $this->saved($entries, $date, $submission !== null));
    }

    public function destroy(Request $request, Attendance $attendance): RedirectResponse
    {
        $student = $attendance->student;
        abort_if($student === null, 404);
        Gate::authorize('manageAttendance', $student);
        $this->rules->check($this->user($request), $attendance->date->toDateString(), $student->branch_id);
        $this->service->removeStudentAttendance($attendance, $this->user($request)->id, $request->string('reason')->limit(500, '')->toString() ?: null);

        return back()->with('success', __('Student attendance record deleted.'));
    }

    /** The office asks the teachers for the registers of today that are not in. */
    public function remind(Request $request, Reminders $reminders): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($this->rules->isOffice($user), 403);
        $data = $request->validate([
            'session' => ['required', Rule::in(array_column($this->settings->sessions(), 'key'))],
            'class_id' => ['nullable', 'integer'],
        ]);
        $classes = $this->classes->query($user)->active()->when(isset($data['class_id']), fn ($query) => $query->whereKey((int) $data['class_id']))
            ->orderBy('sort_order')->orderBy('name')->get();
        abort_if($classes->isEmpty(), 404);
        $asked = $reminders->now($this->tenant(), $classes->toBase(), $data['session']);
        $this->refuseIf($asked === 0, __('There is nobody to remind: the registers are in, no teacher is responsible, or they were reminded a moment ago.'));

        return back()->with('success', trans_choice(':count teacher was reminded.|:count teachers were reminded.', $asked, ['count' => $asked]));
    }

    /** The plain list of records as a file or for printing. The full reports are on their own page. */
    public function exportReport(Request $request, AttendanceReports $reports): HttpResponse
    {
        $tenant = $this->tenant();
        $user = $this->user($request);
        $data = $request->validate([
            'date_from' => ['required', 'date_format:Y-m-d'],
            'date_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'class_id' => ['nullable', 'integer', Rule::exists('classes', 'id')->where('tenant_id', $tenant->id)],
            'section_id' => ['nullable', 'integer', Rule::exists('student_sections', 'id')->where('tenant_id', $tenant->id)],
            'student_id' => ['nullable', 'integer', Rule::exists('students', 'id')->where('tenant_id', $tenant->id)],
            'session' => ['nullable', Rule::in([...array_keys($this->settings->names()), 'all'])],
            'view' => ['nullable', Rule::in(['students', 'staff'])],
            'format' => ['nullable', Rule::in(['csv', 'pdf'])],
        ]);
        abort_if(($data['view'] ?? 'students') === 'staff' && Gate::denies('viewAny', StaffAttendance::class), 403);

        $report = $reports->make(($data['view'] ?? 'students') === 'staff' ? 'staff_history' : 'history', $user, [
            ...AttendanceReports::NO_FILTERS,
            'from' => $data['date_from'], 'to' => $data['date_to'], 'session' => $data['session'] ?? 'all',
            'class' => (string) ($data['class_id'] ?? ''), 'section' => (string) ($data['section_id'] ?? ''), 'student' => (string) ($data['student_id'] ?? ''),
        ]);
        if (($data['format'] ?? 'csv') === 'pdf') {
            return $reports->print(($data['view'] ?? 'students') === 'staff' ? 'staff_history' : 'history', $report, "{$data['date_from']} – {$data['date_to']}");
        }

        return MoneyList::csv("attendance-{$data['date_from']}-to-{$data['date_to']}.csv", array_column($report['columns'], 'label'), $report['rows']);
    }

    /** The sections of a class, for older pages. */
    public function sections(Request $request): JsonResponse
    {
        $classId = (int) $this->number($request, 'class_id');
        abort_if($classId > 0 && ! $this->classes->allows($this->user($request), $classId), 404);

        return response()->json($this->classes->sections($classId, $this->user($request))->get(['id', 'name', 'class_id']));
    }

    /** @return list<int>|null The sections a teacher is held to in a class; null for the whole class. */
    private function ownSections(User $user, int $classId): ?array
    {
        return $this->classes->sectionLimits($user)[$classId] ?? null;
    }

    /** One month of a student. */
    public function studentHistory(Request $request, Student $student): JsonResponse
    {
        Gate::authorize('manageAttendance', $student);
        $month = $this->day(new Request(['day' => $this->text($request, 'month', 7).'-01']), 'day') ?? $this->today()->startOfMonth()->toDateString();
        $names = $this->settings->names();
        $records = Days::between(Attendance::query(), 'date', $month, $this->today()->parse($month)->endOfMonth()->toDateString())
            ->where('student_id', $student->id)->with('markedBy:id,name')->orderBy('date')->orderBy('id')->get();

        return response()->json([
            'student' => ['id' => $student->id, 'name' => $student->name],
            'month' => substr($month, 0, 7),
            'summary' => $this->service->summarize($records->pluck('status')),
            'history' => $records->map(fn (Attendance $record): array => [
                'date' => $record->date->toDateString(), 'session' => $record->session, 'session_name' => $names[$record->session] ?? $record->session,
                'status' => $record->status, 'note' => $record->note, 'marked_by' => $record->markedBy?->name,
                'check_in' => $record->check_in === null ? null : substr($record->check_in, 0, 5), 'check_out' => $record->check_out === null ? null : substr($record->check_out, 0, 5),
            ])->all(),
        ]);
    }

    /** @return array{by: string|null, at: string, is_late: bool, students: int, marked: int}|null */
    private function submission(int $classId, ?int $sectionId, string $date, string $session): ?array
    {
        $submission = Days::between(AttendanceSubmission::query(), 'date', $date, $date)->where('class_id', $classId)->where('session', $session)
            ->whereIn('section_key', array_unique([0, $sectionId ?? 0]))->with('submitter:id,name')->orderBy('section_key')->first();

        return $submission === null ? null : [
            'by' => $submission->submitter?->name, 'at' => $submission->submitted_at->toIso8601String(),
            'is_late' => $submission->is_late, 'students' => $submission->students, 'marked' => $submission->marked,
        ];
    }

    /** @param list<array<string, mixed>> $entries */
    private function saved(array $entries, string $date, bool $submitted): string
    {
        $absent = array_column(array_filter($entries, fn (array $entry): bool => $entry['status'] === 'absent'), 'student_id');
        $excused = count(app(ApprovedLeave::class)->ofStudents($absent, $date));

        return ($submitted ? __('The register is handed in.') : __('Attendance saved.'))
            .($excused === 0 ? '' : ' '.trans_choice(':count student has approved leave and was saved as on leave.|:count students have approved leave and were saved as on leave.', $excused, ['count' => $excused]));
    }
}

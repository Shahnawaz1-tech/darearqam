<?php

namespace App\Http\Controllers\Admin;

use App\Support\BranchMembership;
use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\Tenant;
use App\Services\AttendanceService;
use App\Support\SafeCsv;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class AttendanceController extends Controller
{
    public function __construct(
        private readonly AttendanceService $service,
        private readonly TenantContext     $tenantContext,
        private readonly StudentAccess     $studentAccess,
    ) {}

    public function index(Request $request): InertiaResponse
    {
        $tenant = $this->tenantContext->current();
        abort_unless($tenant instanceof Tenant, 403);

        $filters = $request->validate([
            'date'       => ['nullable', 'date_format:Y-m-d'],
            'date_from'  => ['nullable', 'date_format:Y-m-d'],
            'date_to'    => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'session'    => ['nullable', Rule::in(['daily', 'morning', 'evening'])],
            'class_id'   => [
                'nullable', 'integer',
                Rule::exists('classes', 'id')->where(
                    fn (QueryBuilder $q) => $q->where('tenant_id', $tenant->id),
                ),
            ],
            'section_id' => ['nullable', 'integer'],
            'view'       => ['nullable', Rule::in(['students', 'staff', 'teachers'])],
            'role'       => ['nullable', Rule::in(['all', 'staff', 'member'])],
            'search'     => ['nullable', 'string', 'max:100'],
        ]);

        $date      = Carbon::parse($filters['date'] ?? Carbon::today()->toDateString());
        $classId   = isset($filters['class_id']) ? (int) $filters['class_id'] : null;
        $sectionId = isset($filters['section_id']) ? (int) $filters['section_id'] : null;
        $session   = $filters['session'] ?? 'morning';
        $view      = $filters['view'] ?? 'students';
        $role      = $filters['role'] ?? 'all';
        $search    = $filters['search'] ?? '';

        // ── Classes & sections ────────────────────────────────────────────
        $classes = MadrasaClass::active()
            ->whereHas('students', fn ($q) => $this->studentAccess->scope($q, $request->user()))
            ->orderBy('name')
            ->get(['id', 'name']);

        $sections = $this->service->sectionsForClass($classId);

        // ── Students ──────────────────────────────────────────────────────
        $students = $this->service->studentsForAttendance(
            $request->user(), $date, $session, $classId, $sectionId, $search,
        );

        // ── Staff / Teachers ──────────────────────────────────────────────
        $branchId = $request->user()->isBranchAdmin()
            ? $this->studentAccess->authorizedBranchId($request->user())
            : null;
        abort_if($request->user()->isBranchAdmin() && $branchId === null, 403);
        $staff = $this->service->staffForAttendance($tenant, $date, $session, $role, $search, $branchId);

        // ── Summaries ─────────────────────────────────────────────────────
        $studentSummary = $this->service->summarize($students->pluck('status'));
        $staffSummary   = $this->service->summarize($staff->pluck('status'));

        // ── Monthly heatmap ───────────────────────────────────────────────
        $monthlySummary = $this->service->monthlySummary($request->user(), $date, $session, $classId);
        $reportStudents = $this->studentAccess->scope(Student::query(), $request->user())
            ->whereNotNull('class_id')
            ->when($classId !== null, fn ($query) => $query->where('class_id', $classId))
            ->when($sectionId !== null, fn ($query) => $query->where('section_id', $sectionId))
            ->orderBy('name')->get(['id', 'name', 'roll_number', 'admission_number', 'class_id']);

        return Inertia::render('admin/attendance', [
            'students'       => $students->values(),
            'staff'          => $staff->values(),
            'classes'        => $classes,
            'sections'       => $sections,
            'date'           => $date->toDateString(),
            'studentSummary' => $studentSummary,
            'staffSummary'   => $staffSummary,
            'monthlySummary' => $monthlySummary,
            'reportStudents' => $reportStudents,
            'filters'        => [
                'date'       => $date->toDateString(),
                'class_id'   => $classId === null ? '' : (string) $classId,
                'section_id' => $sectionId === null ? '' : (string) $sectionId,
                'view'       => $view,
                'session'    => $session,
                'role'       => $role,
                'search'     => $search,
                'date_from'  => $filters['date_from'] ?? '',
                'date_to'    => $filters['date_to'] ?? '',
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $tenant = $this->tenantContext->current();
        abort_unless($tenant instanceof Tenant, 403);

        $validated = $request->validate([
            'date'       => ['required', 'date_format:Y-m-d'],
            'session'    => ['nullable', Rule::in(['daily', 'morning', 'evening'])],
            'attendance' => ['required', 'array', 'min:1'],
            'attendance.*.student_id' => [
                'required', 'integer', 'distinct',
                Rule::exists('students', 'id')->where(
                    fn (QueryBuilder $q) => $q
                        ->where('tenant_id', $tenant->id)
                        ->whereNull('deleted_at'),
                ),
            ],
            'attendance.*.class_id' => [
                'required', 'integer',
                Rule::exists('classes', 'id')->where(
                    fn (QueryBuilder $q) => $q->where('tenant_id', $tenant->id),
                ),
            ],
            'attendance.*.section_id' => ['nullable', 'integer'],
            'attendance.*.status' => [
                'nullable',
                Rule::in(['present', 'absent', 'late', 'half_day', 'leave', 'excused']),
            ],
            'attendance.*.note' => ['nullable', 'string', 'max:200'],
        ]);

        $students = $this->studentAccess->scope(Student::query(), $request->user())
            ->whereKey(array_column($validated['attendance'], 'student_id'))
            ->get(['id', 'class_id', 'section_id'])
            ->keyBy('id');

        $entries = [];
        foreach ($validated['attendance'] as $index => $entry) {
            $student = $students[$entry['student_id']] ?? null;
            if ($student === null) {
                abort(404);
            }

            Gate::authorize('manageAttendance', $student);

            if ((int) $student->class_id !== (int) $entry['class_id']) {
                throw ValidationException::withMessages([
                    "attendance.{$index}.class_id" => __('The selected class does not match this student.'),
                ]);
            }

            if (isset($entry['section_id']) && (int) $entry['section_id'] !== (int) $student->section_id) {
                throw ValidationException::withMessages([
                    "attendance.{$index}.section_id" => __('The selected section does not match this student.'),
                ]);
            }

            $entries[] = [
                'student_id' => $entry['student_id'],
                'class_id'   => $entry['class_id'],
                'section_id' => $student->section_id,
                'status'     => $entry['status'],
                'note'       => $entry['note'] ?? null,
            ];
        }

        $this->service->saveStudentAttendance(
            $tenant,
            $validated['date'],
            $validated['session'] ?? 'morning',
            $entries,
            $request->user()->id,
        );

        return back()->with('success', __('Attendance saved.'));
    }

    public function destroy(Attendance $attendance): RedirectResponse
    {
        Gate::authorize('manageAttendance', $attendance->student);
        $attendance->delete();

        return back()->with('success', __('Student attendance record deleted.'));
    }

    public function exportReport(Request $request): HttpResponse
    {
        $tenant = $this->tenantContext->current();
        abort_unless($tenant instanceof Tenant, 403);

        $validated = $request->validate([
            'date_from' => ['required', 'date_format:Y-m-d'],
            'date_to'   => ['required', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'class_id'  => [
                'nullable', 'integer',
                Rule::exists('classes', 'id')->where('tenant_id', $tenant->id),
            ],
            'section_id' => ['nullable', 'integer'],
            'student_id' => ['nullable', 'integer', Rule::exists('students', 'id')->where('tenant_id', $tenant->id)],
            'session'    => ['nullable', Rule::in(['daily', 'morning', 'evening', 'all'])],
            'view'       => ['nullable', Rule::in(['students', 'staff'])],
            'format'     => ['nullable', Rule::in(['csv', 'pdf'])],
        ]);

        $session  = $validated['session'] ?? 'daily';
        $view     = $validated['view'] ?? 'students';
        $format   = $validated['format'] ?? 'csv';
        $filename = "attendance-{$validated['date_from']}-to-{$validated['date_to']}";

        if ($view === 'staff') {
            $branchId = $request->user()->isBranchAdmin()
                ? $this->studentAccess->authorizedBranchId($request->user())
                : null;
            abort_if($request->user()->isBranchAdmin() && $branchId === null, 403);
            $records = \App\Models\StaffAttendance::with(['user:id,name,email'])
                ->where('tenant_id', $tenant->id)
                ->whereBetween('date', [$validated['date_from'], $validated['date_to']])
                ->when($session !== 'all', fn ($query) => $query->where('session', $session))
                ->whereHas('user', fn ($query) => $query->when($branchId !== null, fn ($users) => app(BranchMembership::class)->limit($users, $branchId, 'users.id', (int) $tenant->id)))
                ->orderBy('date')
                ->get();

            if ($format === 'pdf') {
                return response()->view('attendance-reports.print', [
                    'records' => $records,
                    'view' => $view,
                    'dateFrom' => $validated['date_from'],
                    'dateTo' => $validated['date_to'],
                    'session' => $session,
                ]);
            }

            return response()->streamDownload(function () use ($records): void {
                $output = fopen('php://output', 'w');
                fwrite($output, "\xEF\xBB\xBF");
                fputcsv($output, ['Date', 'Session', 'Name', 'Email', 'Role', 'Status', 'Check In', 'Check Out', 'Note', 'Marked At']);
                foreach ($records as $r) {
                    fputcsv($output, SafeCsv::row([
                        $r->date->toDateString(),
                        $r->session,
                        $r->user?->name,
                        $r->user?->email,
                        $r->role_snapshot,
                        $r->status,
                        $r->check_in,
                        $r->check_out,
                        $r->note,
                        $r->updated_at?->toIso8601String(),
                    ]));
                }
                fclose($output);
            }, $filename.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        $records = Attendance::query()
            ->whereHas('student', fn ($q) => $this->studentAccess->scope($q, $request->user()))
            ->with(['student:id,name,roll_number,admission_number', 'class:id,name', 'section:id,name'])
            ->whereBetween('date', [$validated['date_from'], $validated['date_to']])
            ->when($session !== 'all', fn ($q) => $q->where('session', $session))
            ->when(isset($validated['class_id']), fn ($q) => $q->where('class_id', $validated['class_id']))
            ->when(isset($validated['section_id']), fn ($q) => $q->where('section_id', $validated['section_id']))
            ->when(isset($validated['student_id']), fn ($q) => $q->where('student_id', $validated['student_id']))
            ->orderBy('date')
            ->orderBy('class_id')
            ->orderBy('student_id')
            ->get();

        if ($format === 'pdf') {
            return response()->view('attendance-reports.print', [
                'records' => $records,
                'view' => $view,
                'dateFrom' => $validated['date_from'],
                'dateTo' => $validated['date_to'],
                'session' => $session,
            ]);
        }

        return response()->streamDownload(function () use ($records): void {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['Date', 'Session', 'Class', 'Section', 'Roll/Admission No', 'Student', 'Status', 'Note', 'Marked At']);
            foreach ($records as $record) {
                fputcsv($output, SafeCsv::row([
                    $record->date->toDateString(),
                    $record->session,
                    $record->class?->name,
                    $record->section?->name,
                    $record->student?->roll_number ?? $record->student?->admission_number,
                    $record->student?->name,
                    $record->status,
                    $record->note,
                    $record->updated_at?->toIso8601String(),
                ]));
            }
            fclose($output);
        }, $filename.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * API endpoint: returns sections for a given class (used by frontend filter).
     */
    public function sections(Request $request): \Illuminate\Http\JsonResponse
    {
        $tenant = $this->tenantContext->current();
        abort_unless($tenant instanceof Tenant, 403);

        $classId = (int) $request->query('class_id', 0);
        if ($classId > 0) {
            abort_unless(MadrasaClass::query()->whereKey($classId)
                ->whereHas('students', fn ($query) => $this->studentAccess->scope($query, $request->user()))
                ->exists(), 404);
        }
        $sections = $this->service->sectionsForClass($classId ?: null);

        return response()->json($sections);
    }

    /**
     * Student individual history (last 90 days).
     */
    public function studentHistory(Request $request, Student $student): \Illuminate\Http\JsonResponse
    {
        $tenant = $this->tenantContext->current();
        abort_unless($tenant instanceof Tenant, 403);
        abort_unless((int) $student->tenant_id === (int) $tenant->id, 404);
        Gate::authorize('manageAttendance', $student);

        $yearMonth = $request->query('month', Carbon::today()->format('Y-m'));
        $history   = $this->service->studentMonthlyHistory($student, $yearMonth);

        return response()->json([
            'student' => ['id' => $student->id, 'name' => $student->name],
            'month'   => $yearMonth,
            'history' => $history,
        ]);
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Exam;
use App\Models\Fee;
use App\Models\MadrasaClass;
use App\Models\Notice;
use App\Models\StaffAttendance;
use App\Models\Student;
use App\Models\StudentFeePayment;
use App\Models\StudentSection;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AttendanceService;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class DashboardStatsController extends Controller
{
    public function __invoke(Request $request, TenantContext $tenantContext, AttendanceService $attendanceService): Response
    {
        $tenant = $tenantContext->current();
        abort_unless($tenant !== null, 403);

        $today = Carbon::today();
        $thisMonth = $today->format('Y-m');
        $filters = $request->validate([
            'academic_year' => ['nullable', 'string', 'max:20'],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('tenant_id', $tenant->id)],
            'class_id' => ['nullable', 'integer'],
            'section_id' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
        ]);

        $setupChecklist = null;
        if ($request->user()->isMadrasaAdmin()) {
            $currentSession = AcademicSession::query()->active()->current()->first();
            $setupClasses = $currentSession === null ? collect() : MadrasaClass::query()
                ->where(fn ($query) => $query->where('academic_session_id', $currentSession->id)
                    ->orWhereHas('academicSessions', fn ($sessions) => $sessions->whereKey($currentSession->id)))
                ->get(['id']);
            $classIds = $setupClasses->pluck('id')->map(fn ($id): int => (int) $id)->all();
            $sectionCount = $classIds === [] ? 0 : StudentSection::query()->whereIn('class_id', $classIds)->count();
            $subjectCount = $classIds === [] ? 0 : Subject::query()->whereIn('class_id', $classIds)->where('total_marks', '>', 0)->count();
            $assignedClassCount = $classIds === [] ? 0 : DB::table('teacher_class')->where('tenant_id', $tenant->id)
                ->whereIn('class_id', $classIds)->distinct()->count('class_id');
            $steps = [
                ['key' => 'session', 'label' => 'setup.session', 'href' => '/admin/academic-sessions', 'done' => $currentSession !== null],
                ['key' => 'classes', 'label' => 'setup.classes', 'href' => '/admin/classes', 'done' => $setupClasses->isNotEmpty()],
                ['key' => 'sections', 'label' => 'setup.sections', 'href' => '/admin/sections', 'done' => $classIds !== [] && $sectionCount > 0],
                ['key' => 'subjects', 'label' => 'setup.subjects', 'href' => '/admin/subjects', 'done' => $classIds !== [] && $subjectCount > 0],
                ['key' => 'teachers', 'label' => 'setup.teacherAssignment', 'href' => '/admin/staff', 'done' => $classIds !== [] && $assignedClassCount === count($classIds)],
            ];
            $setupChecklist = ['progress' => count(array_filter($steps, fn (array $step): bool => $step['done'])), 'total' => count($steps), 'steps' => $steps];
        }

        // ── Members ──────────────────────────────────────────────────────
        $members = $tenant->users()
            ->when($request->user()->isBranchAdmin(), fn ($query) => $query->where('users.branch_id', app(StudentAccess::class)->authorizedBranchId($request->user()) ?? 0))
            ->get(['users.id', 'users.name', 'users.email'])
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'role' => $u->pivot->role,
            ])->values();

        // ── Students ─────────────────────────────────────────────────────
        $studentQuery = app(StudentAccess::class)->scope(Student::query(), $request->user())
            ->when(isset($filters['academic_year']), fn ($q) => $q->where('academic_year', $filters['academic_year']))
            ->when(isset($filters['branch_id']) && $request->user()->isMadrasaAdmin(), fn ($q) => $q->where('branch_id', $filters['branch_id']))
            ->when(isset($filters['class_id']), fn ($q) => $q->where('class_id', $filters['class_id']))
            ->when(isset($filters['section_id']), fn ($q) => $q->where('section_id', $filters['section_id']))
            ->when(isset($filters['date_from']), fn ($q) => $q->whereDate('admission_date', '>=', $filters['date_from']))
            ->when(isset($filters['date_to']), fn ($q) => $q->whereDate('admission_date', '<=', $filters['date_to']));
        $totalStudents = (clone $studentQuery)->count();
        $activeStudents = (clone $studentQuery)->where('status', 'active')->count();
        $pendingStudents = (clone $studentQuery)->where('status', 'pending_admission')->count();
        $inactiveStudents = (clone $studentQuery)->whereIn('status', ['inactive', 'suspended', 'withdrawn'])->count();

        // ── Classes ──────────────────────────────────────────────────────
        $classes = MadrasaClass::active()
            ->whereHas('students', fn ($q) => app(StudentAccess::class)->scope($q, $request->user()))
            ->withCount(['students' => fn ($q) => app(StudentAccess::class)->scope($q, $request->user())->where('status', 'active')])
            ->get(['id', 'name', 'type', 'session'])
            ->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'type' => $c->type,
                'session' => $c->session,
                'student_count' => $c->students_count,
            ])->values();

        // ── Attendance today ─────────────────────────────────────────────
        $todayAttendance = Attendance::whereDate('date', $today)
            ->whereHas('student', fn ($q) => app(StudentAccess::class)->scope($q, $request->user()))
            ->when(isset($filters['class_id']), fn ($q) => $q->where('class_id', $filters['class_id']))
            ->selectRaw('status, count(*) as cnt')
            ->groupBy('status')
            ->pluck('cnt', 'status');

        $presentToday = (int) ($todayAttendance['present'] ?? 0);
        $absentToday = (int) ($todayAttendance['absent'] ?? 0);
        $lateToday = (int) ($todayAttendance['late'] ?? 0);

        // ── Staff attendance today (teachers & staff, branch-scoped) ─────
        $teacherIds = $tenant->users()
            ->wherePivotIn('role', [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER])
            ->when($request->user()->isBranchAdmin(), fn ($q) => $q->where('users.branch_id', app(StudentAccess::class)->authorizedBranchId($request->user()) ?? 0))
            ->pluck('users.id');
        $staffToday = StaffAttendance::whereDate('date', $today)
            ->whereIn('user_id', $teacherIds)
            ->selectRaw('status, count(*) as cnt')
            ->groupBy('status')
            ->pluck('cnt', 'status');
        $staffMarkedToday = (int) $staffToday->sum();
        $staffPresentToday = (int) ($staffToday['present'] ?? 0) + (int) ($staffToday['late'] ?? 0);

        // ── Fees this month ──────────────────────────────────────────────
        $feeSummary = Fee::where('month', $thisMonth)
            ->whereHas('student', fn ($q) => app(StudentAccess::class)->scope($q, $request->user()))
            ->selectRaw('SUM(amount) as total, SUM(paid_amount) as collected, SUM(amount - paid_amount) as pending')
            ->first();

        // Overdue (past due, still pending)
        $overdueCount = Fee::overdue()
            ->whereHas('student', fn ($q) => app(StudentAccess::class)->scope($q, $request->user()))
            ->count();

        // ── Recent notices ───────────────────────────────────────────────
        $notices = Notice::published()
            ->latest('published_at')
            ->limit(5)
            ->get(['id', 'title', 'type', 'published_at'])
            ->map(fn ($n) => [
                'id' => $n->id,
                'title' => $n->title,
                'type' => $n->type,
                'published_at' => $n->published_at?->toDateString(),
            ])->values();

        $absentStudents = Attendance::with(['student:id,name,roll_number', 'class:id,name'])
            ->whereDate('date', $today)
            ->where('status', 'absent')
            ->whereHas('student', fn ($q) => app(StudentAccess::class)->scope($q, $request->user()))
            ->when(isset($filters['class_id']), fn ($q) => $q->where('class_id', $filters['class_id']))
            ->limit(20)
            ->get()
            ->map(fn (Attendance $attendance): array => [
                'id' => $attendance->student_id,
                'name' => $attendance->student?->name,
                'roll_number' => $attendance->student?->roll_number,
                'class_name' => $attendance->class?->name,
            ])->values();

        $upcomingExams = Exam::whereDate('exam_date', '>=', $today)
            ->where('is_published', true)
            ->whereIn('class_id', (clone $studentQuery)->select('class_id')->whereNotNull('class_id'))
            ->when(isset($filters['class_id']), fn ($q) => $q->where('class_id', $filters['class_id']))
            ->orderBy('exam_date')
            ->limit(10)
            ->get(['id', 'title', 'exam_date', 'class_id'])
            ->map(fn (Exam $exam): array => [
                'id' => $exam->id,
                'title' => $exam->title,
                'date' => $exam->exam_date?->toDateString(),
            ])->values();

        $recentPayments = StudentFeePayment::with('student:id,name,roll_number')
            ->whereHas('student', fn ($q) => app(StudentAccess::class)->scope($q, $request->user()))
            ->latest('paid_at')
            ->limit(10)
            ->get()
            ->map(fn (StudentFeePayment $payment): array => [
                'id' => $payment->id,
                'student' => $payment->student?->name,
                'amount' => $payment->amount,
                'paid_at' => $payment->paid_at?->toDateString(),
                'receipt' => $payment->receipt_number,
            ])->values();

        // ── Students List ────────────────────────────────────────────────
        $studentsList = (clone $studentQuery)
            ->with('class:id,name')
            ->latest('id')
            ->limit(10)
            ->get()
            ->map(fn ($s) => [
                'id' => $s->id,
                'name' => $s->name,
                'father_name' => $s->father_name ?? '—',
                'class_name' => $s->class?->name ?? 'Unassigned',
                'roll_number' => $s->roll_number ? (str_starts_with($s->roll_number, '#') ? $s->roll_number : '#'.$s->roll_number) : '#'.$s->admission_number,
                'admission_date' => $s->admission_date ? $s->admission_date->format('d M Y') : '—',
                'status' => $s->status ?? 'active',
            ])->values()->all();

        // ── Recent Activities ────────────────────────────────────────────
        $activities = app(StudentAccess::class)->scope(Student::query(), $request->user())->latest('created_at')
            ->limit(5)
            ->get()
            ->map(fn (Student $student): array => [
                'id' => $student->id,
                'title' => 'New student added',
                'description' => $student->name.' enrolled'.($student->class_id ? '' : ' (unassigned)'),
                'time' => $student->created_at?->diffForHumans(),
                'type' => 'student',
                'color' => 'emerald',
            ])->values()->all();

        // ── Attendance trend (last 7 days) ───────────────────────────────
        // One grouped query instead of two per day (was 14 queries).
        $trendStart = Carbon::today()->subDays(6);
        $trendRows = Attendance::query()
            ->whereDate('date', '>=', $trendStart)
            ->whereDate('date', '<=', $today)
            ->whereHas('student', fn ($q) => app(StudentAccess::class)->scope($q, $request->user()))
            ->selectRaw("date(date) as day, count(*) as total, sum(case when status in ('present', 'late') then 1 else 0 end) as present")
            ->groupBy('day')
            ->get()
            ->keyBy('day');
        $trend = collect(range(6, 0))
            ->map(function (int $daysAgo) use ($trendRows): array {
                $day = Carbon::today()->subDays($daysAgo);
                $row = $trendRows->get($day->toDateString());
                $total = (int) ($row->total ?? 0);

                return [
                    'day' => $day->format('D'),
                    'date' => $day->toDateString(),
                    'total' => $total,
                    'rate' => $total > 0 ? round(((int) $row->present / $total) * 100, 1) : 0,
                ];
            })->values()->all();

        // Real growth: admissions this month vs. last month.
        $monthStart = $today->copy()->startOfMonth();
        $admittedThisMonth = (clone $studentQuery)->where('created_at', '>=', $monthStart)->count();
        $admittedLastMonth = (clone $studentQuery)
            ->where('created_at', '>=', $monthStart->copy()->subMonth())
            ->where('created_at', '<', $monthStart)
            ->count();

        return Inertia::render('admin/dashboard', [
            'tenantName' => $tenant->name,
            'userName' => $request->user()?->name ?? 'Administrator',
            'todayDate' => $today->toDateString(),
            'todayLabel' => $today->format('l, j F Y'),
            'currentMonthLabel' => $today->format('F Y'),
            'members' => $members,
            'stats' => [
                'totalStudents' => $totalStudents,
                'activeStudents' => $activeStudents,
                'pendingStudents' => $pendingStudents,
                'inactiveStudents' => $inactiveStudents,
                'totalClasses' => $classes->count(),
                'totalTeachers' => $teacherIds->count(),
                // Teachers & staff present today; null until someone is marked.
                'staffPresentToday' => $staffMarkedToday > 0 ? $staffPresentToday : null,
                'totalSections' => Schema::hasTable('student_sections')
                    ? StudentSection::query()->when($request->user()->isBranchAdmin(), fn ($q) => $q->where('branch_id', app(StudentAccess::class)->authorizedBranchId($request->user()) ?? 0))->count()
                    : 0,
                'totalBranches' => Schema::hasTable('branches')
                    ? Branch::where('tenant_id', $tenant->id)->when($request->user()->isBranchAdmin(), fn ($q) => $q->whereKey(app(StudentAccess::class)->authorizedBranchId($request->user()) ?? 0))->count()
                    : 0,
                'admittedThisMonth' => $admittedThisMonth,
                'admittedLastMonth' => $admittedLastMonth,
                'studentGrowth' => $admittedLastMonth > 0
                    ? round((($admittedThisMonth - $admittedLastMonth) / $admittedLastMonth) * 100, 1)
                    : null,
                'activeGrowth' => $totalStudents > 0 ? round(($activeStudents / $totalStudents) * 100, 1) : 0,
                'inactiveGrowth' => $totalStudents > 0 ? round(($inactiveStudents / $totalStudents) * 100, 1) : 0,
                'presentToday' => $presentToday,
                'absentToday' => $absentToday,
                'lateToday' => $lateToday,
                'feeTotal' => (int) ($feeSummary->total ?? 0),
                'feeCollected' => (int) ($feeSummary->collected ?? 0),
                'feePending' => (int) ($feeSummary->pending ?? 0),
                'overdueCount' => $overdueCount,
            ],
            'classes' => $classes,
            'notices' => $notices,
            'absentStudents' => $absentStudents,
            'upcomingExams' => $upcomingExams,
            'recentPayments' => $recentPayments,
            'students' => $studentsList,
            'activities' => $activities,
            'attendanceTrend' => $trend,
            'filters' => $filters,
            'setupChecklist' => $setupChecklist,
        ]);
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Exam;
use App\Models\HifzLog;
use App\Models\MadrasaClass;
use App\Models\Notice;
use App\Models\StaffAttendance;
use App\Models\Student;
use App\Models\StudentFeeInvoice;
use App\Models\StudentFeePayment;
use App\Models\StudentHifzEnrollment;
use App\Models\StudentSection;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Attendance\AttendanceSettings;
use App\Services\Attendance\Rate;
use App\Services\Attendance\SessionClock;
use App\Services\DemoDataService;
use App\Services\SetupChecklist;
use App\Support\NavigationPermissions;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class DashboardStatsController extends Controller
{
    public function __construct(private readonly DemoDataService $demoDataService) {}

    public function __invoke(Request $request, TenantContext $tenantContext): Response
    {
        $tenant = $tenantContext->current();
        abort_unless($tenant !== null, 403);
        $canViewFees = (bool) (app(NavigationPermissions::class)->for($request->user())['fees.view'] ?? false);

        // The day of the madrasa, not of the server.
        $today = Carbon::parse(app(SessionClock::class)->today());
        $thisMonth = $today->format('Y-m');
        $currentSession = AcademicSession::query()->active()->current()->first(['id', 'name', 'code']);
        $filters = $request->validate([
            'academic_session_id' => ['nullable', 'integer', Rule::exists('academic_sessions', 'id')->where('tenant_id', $tenant->id)],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('tenant_id', $tenant->id)],
            'class_id' => ['nullable', 'integer', Rule::exists('classes', 'id')->where('tenant_id', $tenant->id)],
            'section_id' => ['nullable', 'integer'],
            'attendance_period' => ['nullable', Rule::in(['today', 'week', 'month', 'custom'])],
            'attendance_session' => ['nullable', Rule::in(['all', AttendanceSettings::LEGACY, ...app(AttendanceSettings::class)->keys()])],
            'attendance_from' => ['nullable', 'date_format:Y-m-d'],
            'attendance_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:attendance_from'],
        ]);
        $sessionId = isset($filters['academic_session_id']) ? (int) $filters['academic_session_id'] : $currentSession?->id;
        $attendancePeriod = $filters['attendance_period'] ?? 'week';
        $attendanceSession = $filters['attendance_session'] ?? 'all';
        [$attendanceStart, $attendanceEnd] = match ($attendancePeriod) {
            'today' => [$today->copy(), $today->copy()],
            'month' => [$today->copy()->startOfMonth(), $today->copy()],
            'custom' => [Carbon::parse($filters['attendance_from'] ?? $today->copy()->subDays(6)->toDateString()), Carbon::parse($filters['attendance_to'] ?? $today->toDateString())],
            default => [$today->copy()->subDays(6), $today->copy()],
        };
        abort_if($attendanceStart->diffInDays($attendanceEnd) > 92, 422, __('Custom attendance ranges cannot exceed 93 days.'));
        $scopeStudentQuery = fn ($query) => app(StudentAccess::class)->scope($query, $request->user())
            ->when(isset($filters['branch_id']) && $request->user()->isMadrasaAdmin(), fn ($students) => $students->where('branch_id', $filters['branch_id']))
            ->when($sessionId !== null, fn ($students) => $students->where(function ($sessionQuery) use ($sessionId): void {
                $sessionQuery->where('academic_session_id', $sessionId)
                    ->orWhereHas('enrollments', fn ($enrollments) => $enrollments->where('academic_session_id', $sessionId)->where('status', 'active'));
            }));
        $academicSessions = AcademicSession::query()
            ->where('is_active', true)
            ->orderByDesc('is_current')->orderByDesc('starts_at')
            ->get(['id', 'name', 'code', 'is_current'])
            ->map(fn (AcademicSession $session): array => [
                'id' => (int) $session->id,
                'name' => $session->name,
                'code' => $session->code,
                'isCurrent' => (bool) $session->is_current,
            ])->values();
        $branches = $request->user()->isMadrasaAdmin()
            ? Branch::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])
                ->map(fn (Branch $branch): array => ['id' => (int) $branch->id, 'name' => $branch->name])->values()
            : collect();

        // ── Members ──────────────────────────────────────────────────────
        $members = $tenant->users()
            ->when($request->user()->isBranchAdmin(), fn ($query) => $query->where('tenant_user.branch_id', app(StudentAccess::class)->authorizedBranchId($request->user()) ?? 0))
            ->get(['users.id', 'users.name', 'users.email'])
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'role' => $u->pivot->role,
            ])->values();

        // ── Students ─────────────────────────────────────────────────────
        $studentQuery = $scopeStudentQuery(Student::query())
            ->when(isset($filters['class_id']), fn ($q) => $q->where('class_id', $filters['class_id']))
            ->when(isset($filters['section_id']), fn ($q) => $q->where('section_id', $filters['section_id']));
        $totalStudents = (clone $studentQuery)->count();
        $activeStudents = (clone $studentQuery)->where('status', 'active')->count();
        $pendingStudents = (clone $studentQuery)->where('status', 'pending_admission')->count();
        $inactiveStudents = (clone $studentQuery)->whereIn('status', ['inactive', 'suspended', 'withdrawn'])->count();

        // ── Classes ──────────────────────────────────────────────────────
        $classes = MadrasaClass::active()
            ->when($sessionId !== null, fn ($query) => $query->where(function ($sessionQuery) use ($sessionId): void {
                $sessionQuery->where('academic_session_id', $sessionId)
                    ->orWhereHas('academicSessions', fn ($sessions) => $sessions->whereKey($sessionId));
            }))
            ->when($request->user()->isBranchAdmin(), fn ($query) => $query->where('branch_id', app(StudentAccess::class)->authorizedBranchId($request->user()) ?? 0))
            ->when(isset($filters['branch_id']) && $request->user()->isMadrasaAdmin(), fn ($query) => $query->where('branch_id', $filters['branch_id']))
            ->withCount(['students' => fn ($q) => $scopeStudentQuery($q)->where('status', 'active')])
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
            ->whereHas('student', fn ($q) => $scopeStudentQuery($q))
            ->when(isset($filters['class_id']), fn ($q) => $q->where('class_id', $filters['class_id']))
            ->when($attendanceSession !== 'all', fn ($q) => $q->where('session', $attendanceSession))
            ->selectRaw('status, count(*) as cnt, count(distinct student_id) as people')
            ->groupBy('status')
            ->get()->keyBy('status');

        // People, not records: who comes in the morning and the evening is one student.
        $presentToday = (int) ($todayAttendance->get('present')->people ?? 0);
        $absentToday = (int) ($todayAttendance->get('absent')->people ?? 0);
        $lateToday = (int) ($todayAttendance->get('late')->people ?? 0);
        $attendanceRate = Rate::here($todayAttendance->pluck('cnt', 'status')->all());

        // ── Staff attendance today (teachers & staff, branch-scoped) ─────
        $teacherIds = $tenant->users()
            ->wherePivotIn('role', [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER])
            ->when($request->user()->isBranchAdmin(), fn ($q) => $q->where('tenant_user.branch_id', app(StudentAccess::class)->authorizedBranchId($request->user()) ?? 0))
            ->when(isset($filters['branch_id']) && $request->user()->isMadrasaAdmin(), fn ($q) => $q->where('tenant_user.branch_id', $filters['branch_id']))
            ->pluck('users.id');
        $staffToday = StaffAttendance::whereDate('date', $today)
            ->whereIn('user_id', $teacherIds)
            ->get(['user_id', 'status']);
        $staffMarkedToday = $staffToday->unique('user_id')->count();
        $staffPresentToday = $staffToday->whereIn('status', AttendanceSettings::ATTENDED)->unique('user_id')->count();

        $quranPrograms = StudentHifzEnrollment::query()
            ->whereHas('student', fn ($query) => $scopeStudentQuery($query)->where('status', 'active'))
            ->selectRaw('SUM(CASE WHEN hifz_program = 1 THEN 1 ELSE 0 END) as hifz_students, SUM(CASE WHEN nazra_program = 1 THEN 1 ELSE 0 END) as nazra_students')
            ->first();
        $hifzStudents = (int) ($quranPrograms->hifz_students ?? 0);
        $nazraStudents = (int) ($quranPrograms->nazra_students ?? 0);

        // ── Fees this month ──────────────────────────────────────────────
        $feeSummary = $canViewFees ? StudentFeeInvoice::live()->where('billing_month', $thisMonth)
            ->whereHas('student', fn ($q) => $scopeStudentQuery($q))
            ->selectRaw('SUM(total) as total, SUM(paid_amount) as collected, SUM(total) - SUM(paid_amount) as pending')
            ->first() : null;

        $feeOutstanding = $canViewFees ? StudentFeeInvoice::owing()->whereHas('student', fn ($q) => $scopeStudentQuery($q))
            ->selectRaw('COALESCE(SUM(total) - SUM(paid_amount), 0) as outstanding')
            ->value('outstanding') : 0;
        // Overdue (past due with something left to pay, part-paid bills included)
        $overdueFees = $canViewFees ? StudentFeeInvoice::overdue()
            ->whereHas('student', fn ($q) => $scopeStudentQuery($q))
            ->selectRaw('COALESCE(SUM(total) - SUM(paid_amount), 0) as outstanding, COUNT(*) as count')
            ->first() : null;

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
            ->whereHas('student', fn ($q) => $scopeStudentQuery($q))
            ->when(isset($filters['class_id']), fn ($q) => $q->where('class_id', $filters['class_id']))
            ->limit(20)
            ->get()
            ->map(fn (Attendance $attendance): array => [
                'id' => $attendance->student_id,
                'name' => $attendance->student?->name,
                'roll_number' => $attendance->student?->roll_number,
                'class_name' => $attendance->class?->name,
            ])->values();

        // "Published" means results are out, so an upcoming exam is any not cancelled.
        $upcomingExams = Exam::whereDate('exam_date', '>=', $today)
            ->notCancelled()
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

        $recentPayments = $canViewFees ? StudentFeePayment::with(['student:id,name,roll_number,class_id', 'student.class:id,name'])
            ->whereHas('student', fn ($q) => $scopeStudentQuery($q))
            ->latest('paid_at')
            ->limit(10)
            ->get()
            ->map(fn (StudentFeePayment $payment): array => [
                'id' => $payment->id,
                'student' => $payment->student?->name,
                'class' => $payment->student?->class?->name,
                'amount' => $payment->amount,
                'paid_at' => $payment->paid_at?->toDateString(),
                'receipt' => $payment->receipt_number,
            ])->values() : collect();

        // ── Students List ────────────────────────────────────────────────
        $studentsList = (clone $studentQuery)
            ->with(['class:id,name', 'section:id,name'])
            ->latest('id')
            ->limit(10)
            ->get()
            ->map(fn ($s) => [
                'id' => $s->id,
                'admission_number' => $s->admission_number,
                'section_name' => $s->section?->name,
                'name' => $s->name,
                'father_name' => $s->father_name ?? '—',
                'class_name' => $s->class?->name ?? __('Unassigned'),
                'roll_number' => $s->roll_number ? (str_starts_with($s->roll_number, '#') ? $s->roll_number : '#'.$s->roll_number) : '#'.$s->admission_number,
                'admission_date' => $s->admission_date ? $s->admission_date->translatedFormat('d M Y') : '—',
                'status' => $s->status ?? 'active',
            ])->values()->all();

        // ── Recent Activities from scoped source records ─────────────────
        $activityRows = collect();
        foreach ($scopeStudentQuery(Student::query())->latest('created_at')->limit(4)->get(['id', 'name', 'class_id', 'created_at']) as $student) {
            $activityRows->push([
                'id' => 'student-'.$student->id,
                'title' => __('New student added'),
                'description' => __($student->class_id ? ':name enrolled' : ':name enrolled (unassigned)', ['name' => $student->name]),
                'time' => $student->created_at?->diffForHumans(),
                'type' => 'student',
                'color' => 'emerald',
                '_sort' => $student->created_at?->getTimestamp() ?? 0,
            ]);
        }
        foreach (Attendance::query()->with('student:id,name')
            ->whereHas('student', fn ($query) => $scopeStudentQuery($query))
            ->latest('marked_at')->limit(4)->get(['id', 'student_id', 'status', 'marked_at', 'created_at']) as $attendance) {
            $eventTime = $attendance->marked_at ?? $attendance->created_at;
            $activityRows->push([
                'id' => 'attendance-'.$attendance->id,
                'title' => __('Attendance marked'),
                'description' => ($attendance->student?->name ?? __('Student')).' · '.__(ucfirst((string) $attendance->status)),
                'time' => $eventTime?->diffForHumans(),
                'type' => 'attendance',
                'color' => 'blue',
                '_sort' => $eventTime?->getTimestamp() ?? 0,
            ]);
        }
        foreach ($recentPayments->take(4) as $payment) {
            $activityRows->push([
                'id' => 'fee-'.$payment['id'],
                'title' => __('Fee payment received'),
                'description' => ($payment['student'] ?? __('Student')).' · Rs '.number_format((float) $payment['amount']),
                'time' => $payment['paid_at'] ?? '',
                'type' => 'fee',
                'color' => 'amber',
                '_sort' => $payment['paid_at'] ? Carbon::parse($payment['paid_at'])->getTimestamp() : 0,
            ]);
        }
        foreach (HifzLog::query()->with('student:id,name')
            ->whereHas('student', fn ($query) => $scopeStudentQuery($query))
            ->latest('created_at')->limit(4)->get(['id', 'student_id', 'type', 'created_at']) as $log) {
            $activityRows->push([
                'id' => 'hifz-'.$log->id,
                'title' => __('Hifz progress recorded'),
                'description' => ($log->student?->name ?? __('Student')).' · '.__(ucfirst((string) $log->type)),
                'time' => $log->created_at?->diffForHumans(),
                'type' => 'hifz',
                'color' => 'emerald',
                '_sort' => $log->created_at?->getTimestamp() ?? 0,
            ]);
        }
        $activities = $activityRows->sortByDesc('_sort')->take(8)
            ->map(fn (array $activity): array => collect($activity)->except('_sort')->all())
            ->values()->all();

        // ── Attendance trend (last 7 days) ───────────────────────────────
        // One grouped query instead of two per day (was 14 queries).
        $trendRows = Attendance::query()
            ->where('date', '>=', $attendanceStart->toDateString())->where('date', '<', $attendanceEnd->copy()->addDay()->toDateString())
            ->when($attendanceSession !== 'all', fn ($query) => $query->where('session', $attendanceSession))
            ->when(isset($filters['class_id']), fn ($query) => $query->where('class_id', $filters['class_id']))
            ->whereHas('student', fn ($q) => $scopeStudentQuery($q))
            ->toBase()->selectRaw('date(date) as day, status, count(*) as total')
            ->groupBy('day', 'status')
            ->get()
            ->groupBy('day')->map(fn ($rows) => $rows->pluck('total', 'status')->map(fn (mixed $value): int => (int) $value)->all());
        $trend = collect();
        for ($day = $attendanceStart->copy(); $day->lte($attendanceEnd); $day->addDay()) {
            $counts = $trendRows->get($day->toDateString(), []);
            $total = array_sum($counts);

            $trend->push([
                'day' => $day->translatedFormat('D'),
                'date' => $day->toDateString(),
                'total' => $total,
                'rate' => Rate::here($counts) ?? 0,
            ]);
        }
        $trend = $trend->values()->all();

        // Real growth: admissions this month vs. last month.
        $monthStart = $today->copy()->startOfMonth();
        $admittedThisMonth = (clone $studentQuery)->where('created_at', '>=', $monthStart)->count();
        $admittedLastMonth = (clone $studentQuery)
            ->where('created_at', '>=', $monthStart->copy()->subMonth())
            ->where('created_at', '<', $monthStart)
            ->count();

        return Inertia::render('admin/dashboard', [
            'tenantName' => $tenant->name,
            'setup' => $request->user()->isMadrasaAdmin() ? app(SetupChecklist::class)->for($tenant) : null,
            'userName' => $request->user()?->name ?? 'Administrator',
            'todayDate' => $today->toDateString(),
            'todayLabel' => $today->translatedFormat('l, j F Y'),
            'currentMonthLabel' => $today->translatedFormat('F Y'),
            'academicSessions' => $academicSessions,
            'branches' => $branches,
            'currentAcademicSession' => $currentSession === null ? null : ['id' => (int) $currentSession->id, 'name' => $currentSession->name, 'code' => $currentSession->code],
            'members' => $members,
            'stats' => [
                'totalStudents' => $totalStudents,
                'activeStudents' => $activeStudents,
                'pendingStudents' => $pendingStudents,
                'inactiveStudents' => $inactiveStudents,
                'totalClasses' => $classes->count(),
                'totalTeachers' => $teacherIds->count(),
                'hifzStudents' => $hifzStudents,
                'nazraStudents' => $nazraStudents,
                // Teachers & staff present today; null until someone is marked.
                'staffPresentToday' => $staffMarkedToday > 0 ? $staffPresentToday : null,
                'totalSections' => Schema::hasTable('student_sections')
                    ? StudentSection::query()
                        ->when($request->user()->isBranchAdmin(), fn ($q) => $q->where('branch_id', app(StudentAccess::class)->authorizedBranchId($request->user()) ?? 0))
                        ->when(isset($filters['branch_id']) && $request->user()->isMadrasaAdmin(), fn ($q) => $q->where('branch_id', $filters['branch_id']))
                        ->count()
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
                'attendanceRate' => $attendanceRate,
                'absentToday' => $absentToday,
                'lateToday' => $lateToday,
                'feeTotal' => (int) ($feeSummary->total ?? 0),
                'feeCollected' => (int) ($feeSummary->collected ?? 0),
                'feePending' => (int) ($feeSummary->pending ?? 0),
                'feeOutstanding' => (int) $feeOutstanding,
                'overdueCount' => (int) ($overdueFees->count ?? 0),
                'overdueAmount' => (int) ($overdueFees->outstanding ?? 0),
            ],
            'classes' => $classes,
            'notices' => $notices,
            'absentStudents' => $absentStudents,
            'upcomingExams' => $upcomingExams,
            'recentPayments' => $recentPayments,
            'students' => $studentsList,
            'activities' => $activities,
            'attendanceTrend' => $trend,
            'attendanceSessions' => app(AttendanceSettings::class)->options(),
            'hasDemo' => $this->demoDataService->status()['has_demo'] === 1,
            'filters' => [
                'academic_session_id' => $sessionId === null ? '' : (string) $sessionId,
                'branch_id' => $filters['branch_id'] ?? '',
                'class_id' => $filters['class_id'] ?? '',
                'attendance_period' => $attendancePeriod,
                'attendance_session' => $attendanceSession,
                'attendance_from' => $attendanceStart->toDateString(),
                'attendance_to' => $attendanceEnd->toDateString(),
            ],
        ]);
    }
}

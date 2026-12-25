<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Exam;
use App\Models\StaffAttendance;
use App\Models\Student;
use App\Models\StudentFeeInvoice;
use App\Models\StudentFeePayment;
use App\Services\Attendance\AttendanceSettings;
use App\Services\Attendance\Days;
use App\Services\Attendance\Rate;
use App\Services\Attendance\SessionClock;
use App\Support\NavigationPermissions;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class ReportsController extends Controller
{
    public function __invoke(Request $request, TenantContext $tenantContext): Response
    {
        $tenant = $tenantContext->current();
        abort_unless($tenant !== null, 403);

        $canViewFees = (bool) (app(NavigationPermissions::class)->for($request->user())['fees.view'] ?? false);
        // The day of the madrasa, not of the server.
        $today = Carbon::parse(app(SessionClock::class)->today());
        $scopeStudents = fn ($q) => app(StudentAccess::class)->scope($q, $request->user());

        // Attendance today
        $todayAtt = Attendance::whereDate('date', $today)
            ->whereHas('student', fn ($q) => $scopeStudents($q))
            ->selectRaw('status, count(*) as total, count(distinct student_id) as people')->groupBy('status')->get()->keyBy('status');

        // Staff attendance today
        $branchId = app(StudentAccess::class)->branchLimit($request->user());
        $teacherIds = $tenant->users()->wherePivotIn('role', ['staff', 'member'])
            ->when($branchId !== null, fn ($query) => $query->where('tenant_user.branch_id', $branchId))
            ->pluck('users.id');
        $staffAtt = StaffAttendance::whereDate('date', $today)->whereIn('user_id', $teacherIds)
            ->get(['user_id', 'status']);

        // Fee summary this month
        $thisMonth = $today->format('Y-m');
        $feeSummary = $canViewFees ? StudentFeeInvoice::live()->where('billing_month', $thisMonth)
            ->whereHas('student', fn ($q) => $scopeStudents($q))
            ->selectRaw('COALESCE(SUM(total),0) as total, COALESCE(SUM(paid_amount),0) as collected')
            ->first() : null;

        // Overdue fees
        $overdueCount = $canViewFees ? StudentFeeInvoice::overdue()
            ->whereHas('student', fn ($q) => $scopeStudents($q))->count() : 0;

        // Students summary
        $totalStudents = $scopeStudents(Student::query())->count();
        $activeStudents = $scopeStudents(Student::query())->where('status', 'active')->count();

        // Upcoming exams
        $upcomingExams = Exam::whereDate('exam_date', '>=', $today)
            ->notCancelled()
            ->when($branchId !== null, fn ($query) => $query->whereHas('class', fn ($class) => $class->where('branch_id', $branchId)))
            ->orderBy('exam_date')
            ->limit(5)
            ->get(['id', 'title', 'exam_date'])
            ->map(fn ($e) => ['id' => $e->id, 'title' => $e->title, 'date' => $e->exam_date?->toDateString()])
            ->values();

        // Recent payments
        $recentPayments = $canViewFees ? StudentFeePayment::with('student:id,name')
            ->whereHas('student', fn ($q) => $scopeStudents($q))
            ->latest('paid_at')->limit(5)->get()
            ->map(fn ($p) => ['student' => $p->student?->name, 'amount' => $p->amount, 'paid_at' => $p->paid_at?->toDateString()])
            ->values() : collect();

        // Attendance trend last 7 days
        $weekStart = $today->copy()->subDays(6);
        $trendRows = Days::between(Attendance::query(), 'date', $weekStart->toDateString(), $today->toDateString())
            ->whereHas('student', fn ($q) => $scopeStudents($q))
            ->toBase()->selectRaw('date(date) as day, status, count(*) as total')
            ->groupBy('day', 'status')->get()->groupBy('day')->map(fn ($rows) => $rows->pluck('total', 'status')->map(fn (mixed $value): int => (int) $value)->all());
        $trend = [];
        for ($d = $weekStart->copy(); $d->lte($today); $d->addDay()) {
            $counts = $trendRows->get($d->toDateString(), []);
            $total = array_sum($counts);
            $trend[] = [
                'day' => $d->translatedFormat('D'),
                'date' => $d->toDateString(),
                'rate' => Rate::here($counts) ?? 0,
                'total' => $total,
            ];
        }

        return Inertia::render('admin/reports', [
            'stats' => [
                'totalStudents' => $totalStudents,
                'activeStudents' => $activeStudents,
                'presentToday' => (int) ($todayAtt->get('present')->people ?? 0),
                'absentToday' => (int) ($todayAtt->get('absent')->people ?? 0),
                'lateToday' => (int) ($todayAtt->get('late')->people ?? 0),
                'attendanceRate' => Rate::here($todayAtt->pluck('total', 'status')->all()),
                'staffPresent' => $staffAtt->whereIn('status', AttendanceSettings::ATTENDED)->unique('user_id')->count(),
                'staffTotal' => $staffAtt->unique('user_id')->count(),
                'feeCollected' => (int) ($feeSummary->collected ?? 0),
                'feeTotal' => (int) ($feeSummary->total ?? 0),
                'overdueCount' => $overdueCount,
            ],
            'upcomingExams' => $upcomingExams,
            'recentPayments' => $recentPayments,
            'attendanceTrend' => $trend,
            'canViewFees' => $canViewFees,
            'todayLabel' => $today->translatedFormat('l, j F Y'),
        ]);
    }
}

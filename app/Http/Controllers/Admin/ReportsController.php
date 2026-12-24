<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Exam;
use App\Models\StaffAttendance;
use App\Models\Student;
use App\Models\StudentFeeInvoice;
use App\Models\StudentFeePayment;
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
        $today = Carbon::today();
        $scopeStudents = fn ($q) => app(StudentAccess::class)->scope($q, $request->user());

        // Attendance today
        $todayAtt = Attendance::whereDate('date', $today)
            ->whereHas('student', fn ($q) => $scopeStudents($q))
            ->selectRaw("sum(case when status='present' then 1 else 0 end) as present, sum(case when status='absent' then 1 else 0 end) as absent, sum(case when status='late' then 1 else 0 end) as late")
            ->first();

        // Staff attendance today
        $branchId = app(StudentAccess::class)->branchLimit($request->user());
        $teacherIds = $tenant->users()->wherePivotIn('role', ['staff', 'member'])
            ->when($branchId !== null, fn ($query) => $query->where('tenant_user.branch_id', $branchId))
            ->pluck('users.id');
        $staffAtt = StaffAttendance::whereDate('date', $today)->whereIn('user_id', $teacherIds)
            ->selectRaw("sum(case when status='present' then 1 else 0 end) as present, count(*) as total")
            ->first();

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
        $trendRows = Attendance::whereBetween('date', [$weekStart->toDateString(), $today->toDateString()])
            ->whereHas('student', fn ($q) => $scopeStudents($q))
            ->selectRaw("date(date) as day, count(*) as total, sum(case when status in ('present','late') then 1 else 0 end) as present")
            ->groupBy('day')->get()->keyBy('day');
        $trend = [];
        for ($d = $weekStart->copy(); $d->lte($today); $d->addDay()) {
            $row = $trendRows->get($d->toDateString());
            $total = (int) ($row->total ?? 0);
            $trend[] = [
                'day' => $d->translatedFormat('D'),
                'date' => $d->toDateString(),
                'rate' => $total > 0 ? round(((int) $row->present / $total) * 100, 1) : 0,
                'total' => $total,
            ];
        }

        return Inertia::render('admin/reports', [
            'stats' => [
                'totalStudents' => $totalStudents,
                'activeStudents' => $activeStudents,
                'presentToday' => (int) ($todayAtt->present ?? 0),
                'absentToday' => (int) ($todayAtt->absent ?? 0),
                'lateToday' => (int) ($todayAtt->late ?? 0),
                'staffPresent' => (int) ($staffAtt->present ?? 0),
                'staffTotal' => (int) ($staffAtt->total ?? 0),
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

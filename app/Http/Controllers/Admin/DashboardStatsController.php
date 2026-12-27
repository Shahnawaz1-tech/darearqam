<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Exam;
use App\Models\MadrasaClass;
use App\Models\Notice;
use App\Models\StaffAttendance;
use App\Models\Student;
use App\Models\StudentFeeInvoice;
use App\Models\StudentFeePayment;
use App\Models\StudentHifzEnrollment;
use App\Models\StudentSection;
use App\Models\Tenant;
use App\Services\Attendance\AttendanceSettings;
use App\Services\Attendance\Days;
use App\Services\Attendance\Rate;
use App\Services\DemoDataService;
use App\Services\OfficeTasks;
use App\Services\SetupChecklist;
use App\Support\NavigationPermissions;
use App\Support\StudentAccess;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The home page of the office: how the madrasa stands today and what waits. */
class DashboardStatsController extends Controller
{
    use ActsInMadrasa;

    public function __construct(
        private readonly StudentAccess $access,
        private readonly DemoDataService $demoData,
    ) {}

    public function __invoke(Request $request, NavigationPermissions $permissions, SetupChecklist $setup, OfficeTasks $tasks): Response
    {
        $tenant = $this->tenant();
        $user = $this->user($request);
        $seesFees = (bool) ($permissions->for($user)['fees.view'] ?? false);
        // The day of the madrasa, not of the server.
        $today = Carbon::parse($this->today()->toDateString());

        $filters = $request->validate([
            'academic_session_id' => ['nullable', 'integer', Rule::exists('academic_sessions', 'id')->where('tenant_id', $tenant->id)],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('tenant_id', $tenant->id)],
        ]);
        $currentSession = AcademicSession::query()->active()->current()->first(['id', 'name', 'code']);
        $sessionId = isset($filters['academic_session_id']) ? (int) $filters['academic_session_id'] : $currentSession?->id;
        $period = $request->query('attendance_period') === 'month' ? 'month' : 'week';
        // The branch an owner chose; everybody else stays in the own one.
        $branchId = $this->access->branchLimit($user) ?? (isset($filters['branch_id']) ? (int) $filters['branch_id'] : null);

        // The students every figure is about.
        $students = fn (): Builder => $this->access->scopeStudents($user)
            ->when($branchId !== null, fn (Builder $query) => $query->where('students.branch_id', $branchId))
            ->when($sessionId !== null, fn (Builder $query) => $query->where(fn (Builder $session) => $session
                ->where('students.academic_session_id', $sessionId)
                ->orWhereHas('enrollments', fn ($enrollments) => $enrollments->where('academic_session_id', $sessionId)->where('status', 'active'))
                // Nobody wrote down a session for this student, so it is the one that runs now.
                ->when($sessionId === $currentSession?->id, fn (Builder $now) => $now->orWhere(fn (Builder $none) => $none
                    ->whereNull('students.academic_session_id')
                    ->whereDoesntHave('enrollments', fn ($enrollments) => $enrollments->where('status', 'active'))))));

        return Inertia::render('admin/dashboard', [
            'tenantName' => $tenant->name,
            'userName' => $user->name,
            'todayDate' => $today->toDateString(),
            'todayLabel' => $today->translatedFormat('l, j F Y'),
            'currentMonthLabel' => $today->translatedFormat('F Y'),
            'setup' => fn (): ?array => $user->isMadrasaAdmin() ? $setup->for($tenant) : null,
            'hasDemo' => fn (): bool => $this->demoData->status()['has_demo'] === 1,
            'academicSessions' => AcademicSession::query()->where('is_active', true)->orderByDesc('is_current')->orderByDesc('starts_at')->get(['id', 'name'])
                ->map(fn (AcademicSession $session): array => ['id' => (int) $session->id, 'name' => $session->name])->values(),
            'currentAcademicSession' => $currentSession === null ? null : ['id' => (int) $currentSession->id, 'name' => $currentSession->name, 'code' => $currentSession->code],
            'branches' => ! $user->isMadrasaAdmin() ? [] : Branch::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])
                ->map(fn (Branch $branch): array => ['id' => (int) $branch->id, 'name' => $branch->name])->values(),
            'filters' => [
                'academic_session_id' => (string) $sessionId,
                'branch_id' => (string) ($filters['branch_id'] ?? ''),
                'attendance_period' => $period,
            ],
            // Asked for again while the page is open; the rest is not.
            'stats' => fn (): array => [
                ...$this->studentFigures($students, $today),
                ...$this->places($tenant, $sessionId, $branchId),
                ...$this->attendanceToday($students, $today),
                ...$this->staff($tenant, $branchId, $today),
                ...($seesFees ? $this->fees($students, $today) : []),
            ],
            'tasks' => fn (): array => $tasks->for($user, $branchId),
            'attendanceTrend' => fn (): array => $this->trend($students, $period === 'month' ? $today->copy()->startOfMonth() : $today->copy()->subDays(6), $today),
            'classes' => fn (): Collection => $this->classes($sessionId, $branchId)
                ->withCount(['students' => fn (Builder $query) => $query->whereIn('students.id', $students()->where('status', 'active')->select('students.id'))])
                ->orderByDesc('students_count')->orderBy('name')->get(['id', 'name'])
                ->map(fn (MadrasaClass $class): array => ['id' => $class->id, 'name' => $class->name, 'student_count' => (int) $class->getAttribute('students_count')])->values(),
            'students' => fn (): Collection => $students()->with('class:id,name')->latest('id')->limit(5)->get()
                ->map(fn (Student $student): array => [
                    'id' => $student->id,
                    'name' => $student->name,
                    'class_name' => $student->class?->name,
                    'number' => $student->admission_number,
                    'admitted_on' => ($student->admission_date ?? $student->created_at)?->toDateString(),
                    'status' => $student->status,
                ])->values(),
            'upcomingExams' => fn (): Collection => Exam::query()->notCancelled()->whereDate('exam_date', '>=', $today)
                ->whereIn('class_id', $students()->whereNotNull('class_id')->select('class_id'))
                ->with('class:id,name,tenant_id')->orderBy('exam_date')->limit(5)->get(['id', 'title', 'exam_date', 'class_id'])
                ->map(fn (Exam $exam): array => [
                    'id' => $exam->id, 'title' => $exam->title, 'class_name' => $exam->class?->name, 'date' => $exam->exam_date?->toDateString(),
                ])->values(),
            'notices' => fn (): Collection => Notice::published()->latest('published_at')->latest('id')->limit(5)->get(['id', 'title', 'published_at'])
                ->map(fn (Notice $notice): array => ['id' => $notice->id, 'title' => $notice->title, 'date' => $notice->published_at?->toDateString()])->values(),
            'recentPayments' => fn (): ?array => ! $seesFees ? null : StudentFeePayment::query()->with(['student:id,name,class_id', 'student.class:id,name'])
                ->whereIn('student_id', $students()->select('students.id'))->latest('paid_at')->latest('id')->limit(5)->get()
                ->map(fn (StudentFeePayment $payment): array => [
                    'id' => $payment->id,
                    'student' => $payment->student?->name,
                    'class_name' => $payment->student?->class?->name,
                    'amount' => (int) $payment->amount,
                    'date' => $payment->paid_at?->toDateString(),
                ])->values()->all(),
        ]);
    }

    /**
     * @param  Closure(): Builder<Student>  $students
     * @return array<string, int>
     */
    private function studentFigures(Closure $students, Carbon $today): array
    {
        $programs = StudentHifzEnrollment::query()->whereIn('student_id', $students()->where('status', 'active')->select('students.id'))
            ->toBase()->selectRaw('SUM(CASE WHEN hifz_program = 1 THEN 1 ELSE 0 END) as hifz, SUM(CASE WHEN nazra_program = 1 THEN 1 ELSE 0 END) as nazra')->first();

        return [
            'totalStudents' => $students()->count(),
            'activeStudents' => $students()->where('status', 'active')->count(),
            // By the day of admission: a list of old students typed in today is no new admission.
            'admittedThisMonth' => $students()->where('students.status', '!=', 'pending_admission')->where(fn (Builder $query) => $query
                ->where(fn (Builder $dated) => $dated->where('students.admission_date', '>=', $today->copy()->startOfMonth()->toDateString())->where('students.admission_date', '<', $today->copy()->addDay()->toDateString()))
                ->orWhere(fn (Builder $undated) => $undated->whereNull('students.admission_date')->where('students.created_at', '>=', $today->copy()->startOfMonth())))->count(),
            'hifzStudents' => (int) ($programs->hifz ?? 0),
            'nazraStudents' => (int) ($programs->nazra ?? 0),
        ];
    }

    /** @return Builder<MadrasaClass> The open classes of the session and branch. */
    private function classes(?int $sessionId, ?int $branchId): Builder
    {
        return MadrasaClass::query()->active()
            ->when($sessionId !== null, fn (Builder $query) => $query->where(fn (Builder $session) => $session
                ->where('academic_session_id', $sessionId)->orWhereHas('academicSessions', fn ($sessions) => $sessions->whereKey($sessionId))))
            ->when($branchId !== null, fn (Builder $query) => $query->where('branch_id', $branchId));
    }

    /** @return array<string, int> */
    private function places(Tenant $tenant, ?int $sessionId, ?int $branchId): array
    {
        return [
            'totalClasses' => $this->classes($sessionId, $branchId)->count(),
            'totalSections' => StudentSection::query()->when($branchId !== null, fn (Builder $query) => $query->where('branch_id', $branchId))->count(),
            'totalBranches' => Branch::query()->where('tenant_id', $tenant->id)->when($branchId !== null, fn (Builder $query) => $query->whereKey($branchId))->count(),
        ];
    }

    /**
     * People, not records: who comes in the morning and the evening is one student.
     *
     * @param  Closure(): Builder<Student>  $students
     * @return array<string, int|float|null>
     */
    private function attendanceToday(Closure $students, Carbon $today): array
    {
        $rows = Attendance::query()->whereDate('date', $today)->whereIn('student_id', $students()->select('students.id'))
            ->toBase()->selectRaw('status, COUNT(*) as records, COUNT(DISTINCT student_id) as people')->groupBy('status')->get()->keyBy('status');

        return [
            'presentToday' => (int) ($rows->get('present')->people ?? 0),
            'absentToday' => (int) ($rows->get('absent')->people ?? 0),
            'lateToday' => (int) ($rows->get('late')->people ?? 0),
            'attendanceRate' => Rate::here($rows->pluck('records', 'status')->all()),
        ];
    }

    /** @return array{totalTeachers: int, staffPresentToday: int|null} */
    private function staff(Tenant $tenant, ?int $branchId, Carbon $today): array
    {
        $people = $tenant->users()->wherePivotIn('role', [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER])
            ->when($branchId !== null, fn ($query) => $query->where('tenant_user.branch_id', $branchId))->pluck('users.id');
        $marked = StaffAttendance::query()->whereDate('date', $today)->whereIn('user_id', $people)->get(['user_id', 'status']);

        return [
            'totalTeachers' => $people->count(),
            // Unknown until somebody is marked.
            'staffPresentToday' => $marked->isEmpty() ? null : $marked->whereIn('status', AttendanceSettings::ATTENDED)->unique('user_id')->count(),
        ];
    }

    /**
     * @param  Closure(): Builder<Student>  $students
     * @return array<string, int>
     */
    private function fees(Closure $students, Carbon $today): array
    {
        $month = StudentFeeInvoice::live()->where('billing_month', $today->format('Y-m'))->whereIn('student_id', $students()->select('students.id'))
            ->toBase()->selectRaw('SUM(total) as total, SUM(paid_amount) as collected')->first();
        $late = StudentFeeInvoice::overdue()->whereIn('student_id', $students()->select('students.id'))
            ->toBase()->selectRaw('COALESCE(SUM(total) - SUM(paid_amount), 0) as amount, COUNT(*) as bills')->first();

        return [
            'feeTotal' => (int) ($month->total ?? 0),
            'feeCollected' => (int) ($month->collected ?? 0),
            'feeOutstanding' => (int) StudentFeeInvoice::owing()->whereIn('student_id', $students()->select('students.id'))->toBase()->selectRaw('COALESCE(SUM(total) - SUM(paid_amount), 0) as left_to_pay')->value('left_to_pay'),
            'overdueCount' => (int) ($late->bills ?? 0),
            'overdueAmount' => (int) ($late->amount ?? 0),
        ];
    }

    /**
     * One row per day that has records.
     *
     * @param  Closure(): Builder<Student>  $students
     * @return list<array<string, mixed>>
     */
    private function trend(Closure $students, Carbon $from, Carbon $to): array
    {
        return array_values(Days::between(Attendance::query(), 'date', $from->toDateString(), $to->toDateString())->whereIn('student_id', $students()->select('students.id'))
            ->toBase()->selectRaw('SUBSTR(date, 1, 10) as day, status, COUNT(*) as total')->groupByRaw('SUBSTR(date, 1, 10), status')->get()
            ->groupBy('day')->sortKeys()->map(function (Collection $rows, string $day): array {
                $counts = $rows->pluck('total', 'status')->map(fn (mixed $total): int => (int) $total)->all();

                return [
                    'period' => $day,
                    ...array_fill_keys(['present', 'late', 'half_day', 'absent', 'leave', 'excused'], 0),
                    ...$counts,
                    'marked' => array_sum($counts),
                    'percentage' => Rate::here($counts),
                ];
            })->all());
    }
}

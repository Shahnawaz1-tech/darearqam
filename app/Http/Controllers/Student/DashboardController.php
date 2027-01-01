<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Attendance\AsksForPeriod;
use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\ClassDiary;
use App\Models\Exam;
use App\Models\LeaveRequest;
use App\Models\PaymentAccount;
use App\Models\Student;
use App\Models\StudentFeeInvoice;
use App\Models\StudentHifzEnrollment;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\TimetableSlot;
use App\Models\WifaqEntry;
use App\Services\Attendance\AlertSettings;
use App\Services\Attendance\ParentReports;
use App\Services\Attendance\Rate;
use App\Services\Exams\PublishedResults;
use App\Services\MadrasaPrayerTimes;
use App\Services\StudentAccountProvisioner;
use App\Tenancy\MadrasaDatabases;
use App\Tenancy\PlatformDatabase;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    use AsksForPeriod;

    public function __construct(private StudentAccountProvisioner $studentAccounts, private PublishedResults $publishedResults) {}

    public function __invoke(Request $request, TenantContext $context): Response
    {
        return $this->renderPage($request, $context, null, true);
    }

    public function courses(Request $request, TenantContext $context): Response
    {
        return $this->renderPage($request, $context, 'courses');
    }

    public function timetable(Request $request, TenantContext $context): Response
    {
        return $this->renderPage($request, $context, 'timetable');
    }

    public function attendance(Request $request, TenantContext $context, ParentReports $reports): Response
    {
        $student = Student::query()->where('user_id', $request->user()->id)->first();

        return $this->renderPage($request, $context, 'attendance')->with([
            'report' => $student === null ? null : $reports->family($student, $this->period($request, $reports, 'month'), route('student.attendance-report', absolute: false)),
            'leave' => $student === null ? [] : LeaveRequest::query()->where('student_id', $student->id)->orderByDesc('id')->limit(10)->get()
                ->map(fn (LeaveRequest $leave): array => $leave->forFamily())->values(),
        ]);
    }

    public function hifz(Request $request, TenantContext $context): Response
    {
        return $this->renderPage($request, $context, 'hifz');
    }

    public function homework(Request $request, TenantContext $context): Response
    {
        return $this->renderPage($request, $context, 'homework');
    }

    public function results(Request $request, TenantContext $context): Response
    {
        return $this->renderPage($request, $context, 'results');
    }

    public function fees(Request $request, TenantContext $context): Response
    {
        return $this->renderPage($request, $context, 'fees');
    }

    public function diary(Request $request, TenantContext $context): Response
    {
        return $this->renderPage($request, $context, 'diary');
    }

    public function remarks(Request $request, TenantContext $context): Response
    {
        return $this->renderPage($request, $context, 'remarks');
    }

    public function leave(Request $request, TenantContext $context): Response
    {
        return $this->renderPage($request, $context, 'leave');
    }

    public function notices(Request $request, TenantContext $context): Response
    {
        return $this->renderPage($request, $context, 'notices');
    }

    private function renderPage(
        Request $request,
        TenantContext $context,
        ?string $section = null,
    ): Response {
        $tenant = $context->current();
        abort_unless($tenant instanceof Tenant, 403);

        $student = $this->studentAccounts->ensureStudentRecord($request->user(), $tenant, $context);

        if ($student->status === 'pending_admission') {
            return Inertia::render('student/pending-admission', [
                'studentName' => $student->name,
                'schoolName' => $tenant->name,
            ]);
        }

        $props = $this->normalizeDashboardPayload($section === null
            ? $this->dashboardData($student, $tenant, null)
            : $this->sectionData($student, $tenant, $section));

        return Inertia::render(
            $section === null ? 'student/dashboard' : 'student/section',
            [...$props, 'section' => $section],
        );
    }

    /** Load only the data used by the selected section. */
    private function sectionData(Student $student, Tenant $tenant, string $section): array
    {
        $id = (int) $student->id;
        $today = CarbonImmutable::now($tenant->timezone ?: 'Asia/Karachi')->startOfDay();
        $data = ['student' => [
            'id' => $id, 'name' => $student->name, 'class' => $student->class?->name ?? '',
            'roll' => $student->roll_number ?? '',
        ], 'historyPagination' => null];

        switch ($section) {
            case 'courses':
                $enrollment = $student->enrollments()->where('status', 'active')->with('class:id,name')
                    ->orderByDesc('started_at')->orderByDesc('id')->first();
                $class = $enrollment?->class;
                $data['currentDarja'] = $class === null ? null : ['id' => $class->id, 'name' => $class->name, 'academicYear' => $enrollment->academic_year];
                $data['subjects'] = $class === null ? [] : Subject::forFamily((int) $class->id, (int) $class->id === (int) $student->class_id ? $student->section_id : null);
                break;
            case 'timetable':
                $data['timetable'] = TimetableSlot::forFamily($student);
                $data['upcomingExams'] = Exam::comingFor($student, $today->toDateString());
                break;
            case 'attendance':
                $counts = Attendance::query()->where('student_id', $id)->toBase()
                    ->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status')
                    ->map(fn ($count): int => (int) $count);
                $percent = Rate::here($counts->all());
                $limit = app(AlertSettings::class)->all()['low_percent'];
                $data['attendance'] = [
                    'percent' => $percent, 'present' => $counts->get('present', 0) + $counts->get('late', 0),
                    'absent' => $counts->get('absent', 0), 'total' => $counts->sum(),
                    'days' => Attendance::forFamily($id, 60),
                    'trend' => $limit === null || $percent === null ? null : ($percent < $limit ? 'dropping' : 'steady'),
                ];
                $data['leave'] = LeaveRequest::query()->where('student_id', $id)->orderByDesc('id')->limit(10)->get()
                    ->map(fn (LeaveRequest $leave) => $leave->forFamily())->values();
                break;
            case 'homework':
                $work = app(\App\Services\FamilyHomework::class)->page($student, request());
                $data['homework'] = $work['items'];
                $data['homeworkPagination'] = $work['pagination'];
                $data['homeworkFilters'] = $work['filters'];
                $data['kpis'] = ['dueHomework' => $work['pending'], 'overdueHomework' => $work['overdue']];
                break;
            case 'results':
                $data['resultsHistory'] = $this->publishedResults->of($student, 60);
                $data['wifaqResults'] = WifaqEntry::publishedFor($id);
                $data['upcomingExams'] = Exam::comingFor($student, $today->toDateString());
                break;
            case 'fees':
                $bills = StudentFeeInvoice::live()->where('student_id', $id);
                $totals = (clone $bills)->toBase()->selectRaw('coalesce(sum(total), 0) as billed, coalesce(sum(paid_amount), 0) as paid')->first();
                $page = $this->historyPage((clone $bills)->count());
                $data['fees'] = ['amount' => (int) $totals->billed, 'paid' => (int) $totals->paid,
                    'history' => StudentFeeInvoice::forFamily($id, 20, ($page->currentPage() - 1) * 20)];
                $data['historyPagination'] = $this->pagination($page);
                $data['howToPay'] = PaymentAccount::forOwing($id);
                break;
            case 'diary':
                $data['diary'] = ClassDiary::forFamily($student);
                break;
            case 'remarks':
                $page = DB::table('student_remarks as r')->leftJoin('users as u', 'u.id', '=', 'r.teacher_id')
                    ->where('r.tenant_id', $tenant->id)->where('r.student_id', $id)
                    ->orderByDesc('r.date')->orderByDesc('r.id')
                    ->paginate(20, ['r.id', 'r.category', 'r.body', 'r.date', 'u.name as teacher'], 'history_page');
                $data['remarks'] = $page->getCollection()->map(fn ($r) => ['id' => (int) $r->id, 'category' => $r->category, 'body' => $r->body, 'date' => $r->date, 'teacher' => $r->teacher ?? ''])->values();
                $data['historyPagination'] = $this->pagination($page);
                break;
            case 'notices':
                $search = is_string(request()->query('search')) ? mb_substr(trim(request()->query('search')), 0, 150) : '';
                $page = DB::table('notices')->where('tenant_id', $tenant->id)->where('is_published', true)
                    ->where(fn ($q) => $q->whereIn('audience', ['all', 'students'])
                        ->orWhere(fn ($sub) => $sub->where('audience', 'class')->where('class_id', $student->class_id)))
                    ->when($search !== '', fn ($q) => $q->where(fn ($text) => $text
                        ->where('title', 'like', "%{$search}%")->orWhere('body', 'like', "%{$search}%")))
                    ->orderByDesc('published_at')->orderByDesc('id')
                    ->paginate(20, ['id', 'title', 'body', 'type', 'published_at'], 'history_page')
                    ->appends(['search' => $search]);
                $data['historySearch'] = $search;
                $data['notices'] = $page->getCollection()->map(fn ($n) => ['id' => (int) $n->id, 'title' => $n->title, 'body' => $n->body ?? '', 'type' => $n->type, 'date' => $n->published_at, 'isNew' => $n->published_at !== null && CarbonImmutable::parse($n->published_at)->greaterThanOrEqualTo($today->subDays(7))])->values();
                $data['historyPagination'] = $this->pagination($page);
                break;
            case 'leave':
                $page = LeaveRequest::query()->where('student_id', $id)->orderByDesc('id')->paginate(20, ['*'], 'history_page');
                $data['leave'] = $page->getCollection()->map(fn (LeaveRequest $leave) => $leave->forFamily())->values();
                $data['historyPagination'] = $this->pagination($page);
                break;
            case 'hifz':
                $data['hifz'] = $this->hifzData($student, $tenant, 'hifz');
                break;
        }

        return $data;
    }

    private function historyPage(int $total): \Illuminate\Pagination\LengthAwarePaginator
    {
        $page = max(1, min((int) request()->query('history_page', 1), max(1, (int) ceil($total / 20))));

        return new \Illuminate\Pagination\LengthAwarePaginator([], $total, 20, $page, [
            'path' => request()->url(), 'pageName' => 'history_page',
        ]);
    }

    private function hifzData(Student $student, Tenant $tenant, ?string $section): array
    {
        $studentId = (int) $student->id;
        $tenantId = (int) $tenant->id;
        $today = CarbonImmutable::now($tenant->timezone ?: 'Asia/Karachi')->startOfDay();
        $hifzEnrollment = StudentHifzEnrollment::query()
            ->where('student_id', $studentId)
            ->first();
        // A Nazra student has a diary too.
        $hifzEnrolled = $hifzEnrollment !== null && ($hifzEnrollment->hifz_program || $hifzEnrollment->nazra_program);
        $hifzLogs = collect();
        $hifzPagination = null;

        if ($hifzEnrolled) {
            $logQuery = DB::table('hifz_logs')->leftJoin('users as u', 'u.id', '=', 'hifz_logs.teacher_id')
                ->where('hifz_logs.tenant_id', $tenantId)
                ->where('hifz_logs.student_id', $studentId)
                ->where('hifz_logs.status', 'completed')
                ->orderByDesc('hifz_logs.date')->orderByDesc('hifz_logs.id')
                ->select([
                    'hifz_logs.id', 'hifz_logs.date', 'hifz_logs.type',
                    'hifz_logs.surah', 'hifz_logs.ayat_from', 'hifz_logs.ayat_to',
                    'hifz_logs.sabaq_para', 'hifz_logs.sabaq_revision',
                    'hifz_logs.from_ref', 'hifz_logs.to_ref', 'hifz_logs.rating',
                    'hifz_logs.remarks', 'u.name as teacher',
                    'hifz_logs.para', 'hifz_logs.page_from', 'hifz_logs.page_to', 'hifz_logs.line_from', 'hifz_logs.line_to',
                    'hifz_logs.total_lines', 'hifz_logs.mistakes', 'hifz_logs.prompts', 'hifz_logs.grade',
                ]);
            if ($section === 'hifz') {
                $logPage = $logQuery->paginate(20, ['*'], 'history_page');
                $hifzLogs = $logPage->getCollection();
                $hifzPagination = $this->pagination($logPage);
            } elseif ($section === null) {
                $hifzLogs = $logQuery->limit(12)->get();
            }
        }

        $paras = (int) ($student->completed_para_count ?? 0);
        $lessons = $hifzLogs->map(fn ($log): array => [
            'id' => (int) $log->id,
            'date' => substr((string) $log->date, 0, 10),
            'type' => $log->type,
            'para' => $log->para === null ? null : (int) $log->para,
            'page_from' => $log->page_from === null ? null : (int) $log->page_from,
            'page_to' => $log->page_to === null ? null : (int) $log->page_to,
            // How it was written down before pages had their own fields.
            'surah' => $log->surah, 'sabaq_para' => $log->sabaq_para, 'sabaq_revision' => $log->sabaq_revision,
            'grade' => $log->grade ?? $log->rating,
            'remarks' => $log->remarks,
            'teacher' => $log->teacher ?? '',
        ])->values();
        $hifz = [
            'enrolled' => $hifzEnrolled,
            'parasDone' => $paras,
            'today' => $lessons->where('date', $today->toDateString())->values(),
            'recent' => $lessons,
            'pagination' => $hifzPagination,
        ];

        return $hifz;
    }

    /** @return array<string, mixed> */
    private function dashboardData(Student $student, Tenant $tenant, ?string $section): array
    {
        $includeSubjects = $section === null || $section === 'courses';
        $tenantId = (int) $tenant->id;
        $studentId = (int) $student->id;
        $classId = $student->class_id ? (int) $student->class_id : null;
        $timezone = $tenant->timezone ?: 'Asia/Karachi';
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $weekStart = $today->startOfWeek();

        $currentEnrollment = $includeSubjects
            ? $student->enrollments()
                ->where('status', 'active')
                ->with('class:id,name,type')
                ->orderByDesc('started_at')
                ->orderByDesc('id')
                ->first()
            : null;
        $currentDarja = $currentEnrollment?->class;
        $subjects = $includeSubjects && $currentDarja !== null
            // The section belongs to the class of the student, not to an older one.
            ? collect(Subject::forFamily((int) $currentDarja->id, (int) $currentDarja->id === $classId ? $student->section_id : null))
            : collect();

        // The same week that the parents see.
        $timetable = TimetableSlot::forFamily($student);
        $now = CarbonImmutable::now($timezone);
        $upcoming = collect($timetable)->where('weekday', $today->dayOfWeek)->map(function (array $slot) use ($today, $now): array {
            $start = CarbonImmutable::parse($today->toDateString().' '.$slot['startsAt'], $today->timezone);
            $end = CarbonImmutable::parse($today->toDateString().' '.$slot['endsAt'], $today->timezone);

            return [
                ...$slot,
                'isPast' => $end->lessThanOrEqualTo($now),
                'isCurrent' => $now->betweenIncluded($start, $end) && $end->greaterThan($now),
                'minutesUntil' => max(0, (int) $now->diffInMinutes($start, false)),
            ];
        })->values();

        $homeworkPage = app(\App\Services\FamilyHomework::class)->page($student, request(), history: $section === 'homework');
        $homework = collect($homeworkPage['items']);

        $attendanceRows = DB::table('attendances')->where('tenant_id', $tenantId)->where('student_id', $studentId)
            ->selectRaw('DATE(attendances.date) as day, status, COUNT(*) as total')
            ->groupBy('day', 'status')->get();
        $present = (int) $attendanceRows->whereIn('status', ['present', 'late'])->sum('total');
        $absent = (int) $attendanceRows->where('status', 'absent')->sum('total');
        $attendanceTotal = (int) $attendanceRows->sum('total');
        $studyHours = app(\App\Services\Attendance\StudyHours::class)->weeks($student, $weekStart);

        // The home page shows the latest result and how it compares to the one before.
        $resultHistory = $this->publishedResults->of($student, $section === 'results' ? 60 : 2);
        $latestResult = $resultHistory[0] ?? null;
        $latestPct = $latestResult['percent'] ?? null;
        $previousPct = $resultHistory[1]['percent'] ?? null;

        $threads = $classId ? DB::table('threads as t')->leftJoin('users as author', 'author.id', '=', 't.author_id')
            ->where('t.tenant_id', $tenantId)->where('t.class_id', $classId)->orderByDesc('t.updated_at')->limit(3)
            ->select('t.id', 't.title', 't.tag', 'author.id as author_id', 'author.name as author', 't.created_at')->get() : collect();
        $threadIds = $threads->pluck('id')->all();
        $messages = $threadIds ? DB::table('thread_messages as m')->leftJoin('users as u', 'u.id', '=', 'm.author_id')
            ->where('m.tenant_id', $tenantId)->whereIn('m.thread_id', $threadIds)->where(function ($q) use ($tenantId): void {
                // Not from someone who has left the madrasa.
                $q->whereNull('m.author_id')->orWhereIn('m.author_id', app(MadrasaDatabases::class)
                    ->values(PlatformDatabase::table('tenant_user')->where('tenant_id', $tenantId), 'user_id'));
            })
            ->orderByDesc('m.created_at')->select('m.id', 'm.thread_id', 'm.body', 'm.tag', 'm.created_at', 'u.name as author')->get()->groupBy('thread_id') : collect();
        $discussion = $threads->map(fn ($thread): array => [
            'id' => (int) $thread->id, 'title' => $thread->title, 'tag' => $thread->tag,
            'author' => $thread->author ?? '', 'createdAt' => $thread->created_at,
            'messages' => $messages->get($thread->id, collect())->take(3)->map(fn ($message): array => ['id' => (int) $message->id, 'author' => $message->author ?? '', 'body' => $message->body, 'tag' => $message->tag, 'createdAt' => $message->created_at])->values(),
        ])->values();

        $month = $today->format('Y-m');
        // The same bills and figures the office and the parents see.
        $bills = StudentFeeInvoice::live()->where('student_id', $studentId);
        $feeTotals = (clone $bills)->toBase()->selectRaw('coalesce(sum(total), 0) as billed, coalesce(sum(paid_amount), 0) as paid')->first();
        $feeAmount = (int) $feeTotals->billed;
        $feePaid = (int) $feeTotals->paid;
        $dueDate = (clone $bills)->owing()->whereNotNull('due_date')->orderBy('due_date')->first()?->due_date?->toDateString();

        $upcomingExams = collect(Exam::comingFor($student, $today->toDateString()));

        $hifz = $this->hifzData($student, $tenant, null);

        $notices = DB::table('notices')->where('tenant_id', $tenantId)->where('is_published', true)
            ->where(function ($q) use ($classId): void {
                $q->whereIn('audience', ['all', 'students'])->orWhere(fn ($sub) => $sub->where('audience', 'class')->where('class_id', $classId));
            })
            ->orderByDesc('published_at')->orderByDesc('id')->limit($section === 'notices' ? 50 : 6)->get(['id', 'title', 'body', 'type', 'published_at'])->map(fn ($notice): array => ['id' => (int) $notice->id, 'title' => $notice->title, 'body' => $notice->body ?? '', 'type' => $notice->type, 'date' => $notice->published_at, 'isNew' => $notice->published_at !== null && CarbonImmutable::parse($notice->published_at)->greaterThanOrEqualTo($today->subDays(7))])->values();
        $remarks = DB::table('student_remarks as r')->leftJoin('users as u', 'u.id', '=', 'r.teacher_id')->where('r.tenant_id', $tenantId)->where('r.student_id', $studentId)->orderByDesc('r.date')->orderByDesc('r.id')->limit($section === 'remarks' ? 100 : 5)->get(['r.id', 'r.category', 'r.body', 'r.date', 'u.name as teacher'])->map(fn ($remark): array => ['id' => (int) $remark->id, 'category' => $remark->category, 'body' => $remark->body, 'date' => $remark->date, 'teacher' => $remark->teacher ?? ''])->values();
        $attendancePct = Rate::here($attendanceRows->groupBy('status')->map(fn ($rows): int => (int) $rows->sum('total'))->all());
        $attendanceLimit = app(AlertSettings::class)->all()['low_percent'];
        $stats = ['student' => $student->name, 'class' => $student->class->name ?? '', 'roll' => $student->roll_number ?? '', 'average' => $latestPct, 'grade' => $latestResult['grade'] ?? null, 'trend' => $latestPct === null || $previousPct === null ? null : round($latestPct - $previousPct, 1), 'todayClasses' => $upcoming->count(), 'nextClassMinutes' => $upcoming->first(fn (array $class): bool => $class['minutesUntil'] > 0)['minutesUntil'] ?? null, 'dueHomework' => $homeworkPage['pending'], 'overdueHomework' => $homeworkPage['overdue']];

        return [
            'student' => [
                'id' => $studentId,
                'name' => $student->name,
                'class' => $student->class?->name ?? '',
                'roll' => $student->roll_number ?? '',
                'admissionNumber' => $student->admission_number ?? $student->registration_number,
                'academicYear' => $student->academic_year ?? $student->session,
                'photo' => $student->photo ? route('student-files.students.photo', $student) : null,
            ],
            'currentDarja' => $currentDarja === null ? null : [
                'id' => (int) $currentDarja->id,
                'name' => $currentDarja->name,
                'academicYear' => $currentEnrollment->academic_year,
            ],
            'kpis' => $stats,
            'subjects' => $subjects,
            'upcoming' => $upcoming,
            'timetable' => $timetable,
            'homework' => $homework,
            'homeworkPagination' => $homeworkPage['pagination'],
            'homeworkFilters' => $homeworkPage['filters'],
            'studyHours' => $studyHours,
            'attendance' => ['percent' => $attendancePct, 'present' => $present, 'absent' => $absent, 'other' => $attendanceTotal - $present - $absent, 'total' => $attendanceTotal, 'days' => $section === 'attendance' ? Attendance::forFamily($studentId, 60) : [], 'trend' => $attendanceLimit === null || $attendancePct === null ? null : ($attendancePct < $attendanceLimit ? 'dropping' : 'steady')],
            'threads' => $discussion, 'messages' => $discussion,
            'fees' => ['month' => $month, 'amount' => $feeAmount, 'paid' => $feePaid, 'balance' => max(0, $feeAmount - $feePaid), 'dueDate' => $dueDate, 'overdue' => (clone $bills)->overdue()->exists(), 'history' => []],
            'latestResult' => $latestResult,
            'resultsHistory' => $resultHistory,
            'howToPay' => null,
            'wifaqResults' => [],
            'upcomingExams' => $upcomingExams,
            'hifz' => $hifz,
            'remarks' => $remarks,
            'leave' => [],
            'notices' => $notices,
            'diary' => [],
            'prayer' => app(MadrasaPrayerTimes::class)->on($today, $tenant),
        ];
    }

    /** @return array<string, mixed> */
    private function pagination(\Illuminate\Contracts\Pagination\LengthAwarePaginator $page): array
    {
        return [
            'page' => $page->currentPage(), 'last' => $page->lastPage(),
            'total' => $page->total(), 'previous' => $page->previousPageUrl(), 'next' => $page->nextPageUrl(),
        ];
    }

    /** @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function normalizeDashboardPayload(array $payload): array
    {
        foreach ($payload as $key => $value) {
            $payload[$key] = $this->normalizeDashboardValue($value);
        }

        return $payload;
    }

    private function normalizeDashboardValue(mixed $value): mixed
    {
        if ($value instanceof Collection) {
            return $value->map(fn (mixed $item): mixed => $this->normalizeDashboardValue($item))->all();
        }

        if (is_array($value)) {
            return array_map(fn (mixed $item): mixed => $this->normalizeDashboardValue($item), $value);
        }

        return $value;
    }
}

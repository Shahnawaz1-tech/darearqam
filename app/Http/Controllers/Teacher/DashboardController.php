<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Attendance\AlertSettings;
use App\Services\Attendance\AttendanceSettings;
use App\Services\Attendance\Rate;
use App\Services\Attendance\SessionClock;
use App\Services\ParentMessageService;
use App\Tenancy\PlatformDatabase;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request, TenantContext $context): Response
    {
        $tenant = $context->current();
        abort_unless($tenant instanceof Tenant, 403);

        $user = $request->user();
        $tenantId = (int) $tenant->id;
        $timezone = $tenant->timezone ?: 'Asia/Karachi';
        $today = CarbonImmutable::now($timezone)->startOfDay();

        $classIds = DB::table('teacher_class')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $user->id)
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('classes')->whereColumn('classes.id', 'teacher_class.class_id')->where('classes.tenant_id', $tenantId)->when($user->branch_id !== null, fn ($branchQuery) => $branchQuery->where('classes.branch_id', $user->branch_id)))
            ->pluck('class_id')
            ->merge(DB::table('timetable_slots as s')->join('classes as cl', 'cl.id', '=', 's.class_id')->where('s.tenant_id', $tenantId)->where('s.teacher_id', $user->id)->where('cl.tenant_id', $tenantId)->when($user->branch_id !== null, fn ($query) => $query->where('cl.branch_id', $user->branch_id))->pluck('s.class_id'))
            ->merge(DB::table('courses as c')->join('classes as cl', 'cl.id', '=', 'c.class_id')->where('c.tenant_id', $tenantId)->where('c.teacher_id', $user->id)->where('cl.tenant_id', $tenantId)->when($user->branch_id !== null, fn ($query) => $query->where('cl.branch_id', $user->branch_id))->pluck('c.class_id'))
            ->unique()->values();

        // Not cached: a teacher must see attendance as soon as it is saved.
        $props = $this->payload($tenantId, $user, $classIds, $today);

        return Inertia::render('teacher/dashboard', $props);
    }

    /**
     * @param  Collection<int, mixed>  $classIds
     * @return array<string, mixed>
     */
    private function payload(int $tenantId, User $user, $classIds, CarbonImmutable $today): array
    {
        $teacherId = (int) $user->id;
        $branchId = $user->branch_id;
        $studentIds = $classIds->isEmpty() ? collect() : DB::table('students')
            ->where('tenant_id', $tenantId)->whereIn('class_id', $classIds->all())->where('status', 'active')->whereNull('deleted_at')
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))->pluck('id');
        $studentsTrend = $classIds->isEmpty() ? 0 : DB::table('students')
            ->where('tenant_id', $tenantId)
            ->whereIn('class_id', $classIds->all())
            ->where('status', 'active')
            ->whereNull('deleted_at')
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->whereBetween('admission_date', [$today->subDays(30)->toDateString(), $today->toDateString()])
            ->count();

        $attendanceToday = $studentIds->isEmpty() ? collect() : DB::table('attendances')
            ->where('tenant_id', $tenantId)->whereIn('student_id', $studentIds->all())->whereDate('date', $today)
            ->get(['status']);
        $attendancePercent = $attendanceToday->isNotEmpty()
            ? Rate::here($attendanceToday->countBy('status')->all())
            : null;

        $schedule = $classIds->isEmpty() ? collect() : DB::table('timetable_slots as s')
            ->leftJoin('courses as c', function ($join) use ($tenantId): void {
                $join->on('c.id', '=', 's.course_id')->where('c.tenant_id', $tenantId);
            })
            ->leftJoin('subjects as sub', 'sub.id', '=', 's.subject_id')
            ->join('classes as cl', function ($join) use ($tenantId, $branchId): void {
                $join->on('cl.id', '=', 's.class_id')->where('cl.tenant_id', $tenantId);
                if ($branchId !== null) {
                    $join->where('cl.branch_id', $branchId);
                }
            })
            ->where('s.tenant_id', $tenantId)->where('s.teacher_id', $teacherId)->whereIn('s.class_id', $classIds->all())
            ->select('s.id', 's.weekday', 's.starts_at', 's.ends_at', 's.room', 's.topic', 's.live_url', DB::raw('COALESCE(sub.name, c.title) as subject'), 'cl.name as class_name')
            ->orderBy('s.weekday')->orderBy('s.starts_at')->get()->map(function ($slot) use ($today): array {
                $classDate = $today->startOfWeek(CarbonImmutable::SUNDAY)->addDays((int) $slot->weekday);
                $start = CarbonImmutable::parse($classDate->toDateString().' '.$slot->starts_at, $today->timezone);
                $end = CarbonImmutable::parse($classDate->toDateString().' '.$slot->ends_at, $today->timezone);
                $now = CarbonImmutable::now($today->timezone);
                $liveUrl = is_string($slot->live_url) && in_array(parse_url($slot->live_url, PHP_URL_SCHEME), ['http', 'https'], true) ? $slot->live_url : null;

                return ['id' => (int) $slot->id, 'weekday' => (int) $slot->weekday, 'subject' => $slot->subject ?? '', 'className' => $slot->class_name,
                    'startsAt' => $slot->starts_at, 'endsAt' => $slot->ends_at, 'room' => $slot->room ?? '', 'topic' => $slot->topic ?? '',
                    'liveUrl' => $liveUrl, 'isPast' => $end->lt($now), 'isCurrent' => $start->lte($now) && $end->gte($now)];
            })->values();
        $upcoming = $schedule->where('weekday', $today->dayOfWeek)->map(function (array $slot) use ($today): array {
            $date = $today->toDateString();

            return [...$slot,
                'startsAt' => CarbonImmutable::parse($date.' '.$slot['startsAt'], $today->timezone)->toIso8601String(),
                'endsAt' => CarbonImmutable::parse($date.' '.$slot['endsAt'], $today->timezone)->toIso8601String()];
        })->values();

        $homework = $classIds->isEmpty() ? collect() : DB::table('homework as h')
            ->leftJoin('classes as cl', 'cl.id', '=', 'h.class_id')
            ->leftJoin('homework_submissions as hs', 'hs.homework_id', '=', 'h.id')
            ->leftJoin('students as submission_students', function ($join) use ($tenantId, $branchId): void {
                $join->on('submission_students.id', '=', 'hs.student_id')->where('submission_students.tenant_id', $tenantId);
                if ($branchId !== null) {
                    $join->where('submission_students.branch_id', $branchId);
                }
            })
            ->where('h.tenant_id', $tenantId)->whereIn('h.class_id', $classIds->all())
            ->select('h.id', 'h.title', 'h.due_at', 'cl.name as class_name')
            ->selectSub(
                DB::table('students as class_students')
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('class_students.class_id', 'h.class_id')
                    ->where('class_students.tenant_id', $tenantId)
                    ->where('class_students.status', 'active')
                    ->whereNull('class_students.deleted_at')
                    ->when($branchId !== null, fn ($query) => $query->where('class_students.branch_id', $branchId)),
                'class_students'
            )
            ->selectRaw("SUM(CASE WHEN hs.status IN ('submitted', 'late', 'graded') AND submission_students.id IS NOT NULL THEN 1 ELSE 0 END) as submitted")
            ->groupBy('h.id', 'h.title', 'h.due_at', 'cl.name')->orderByDesc('h.id')->limit(5)->get()
            ->map(fn ($item): array => [
                'id' => (int) $item->id, 'title' => $item->title, 'className' => $item->class_name,
                'status' => $item->submitted > 0 ? 'submitted' : ($item->due_at && CarbonImmutable::parse($item->due_at)->lt($today) ? 'overdue' : 'pending'),
                'submitted' => (int) $item->submitted, 'total' => (int) $item->class_students,
                'dueAt' => $item->due_at === null ? null : CarbonImmutable::parse($item->due_at, config('app.timezone'))->setTimezone($today->timezone)->toDateString(),
            ])->values();
        $pendingHomework = $classIds->isEmpty() ? 0 : DB::table('homework_submissions as hs')
            ->join('homework as h', 'h.id', '=', 'hs.homework_id')
            ->join('students as hs_students', 'hs_students.id', '=', 'hs.student_id')
            ->where('h.tenant_id', $tenantId)
            ->where('hs_students.tenant_id', $tenantId)
            ->whereIn('h.class_id', $classIds->all())
            ->when($branchId !== null, fn ($query) => $query->where('hs_students.branch_id', $branchId))
            ->whereIn('hs.status', ['submitted', 'late'])
            ->count();

        $performance = $classIds->isEmpty() ? collect() : DB::table('results as r')
            ->join('students as performance_students', 'performance_students.id', '=', 'r.student_id')
            ->join('exams as e', 'e.id', '=', 'r.exam_id')->join('subjects as s', 's.id', '=', 'r.subject_id')
            ->where('r.tenant_id', $tenantId)->where('performance_students.tenant_id', $tenantId)
            ->whereIn('e.class_id', $classIds->all())->where('e.is_published', true)
            ->when($branchId !== null, fn ($query) => $query->where('performance_students.branch_id', $branchId))
            ->leftJoin('exam_subjects as es', fn ($join) => $join->on('es.exam_id', '=', 'r.exam_id')->on('es.subject_id', '=', 'r.subject_id'))
            ->select('s.name as subject')->selectRaw('AVG(r.marks_obtained * 100.0 / NULLIF(COALESCE(es.total_marks, s.total_marks), 0)) as average')->groupBy('s.name')->get();
        $performanceItems = $performance->map(fn ($item): array => ['name' => $item->subject, 'value' => round((float) $item->average, 1)])->sortByDesc('value')->values();

        $announcements = DB::table('notices')->where('tenant_id', $tenantId)->where('is_published', true)
            // A notice for one class is for the teachers of that class.
            ->where(fn ($query) => $query->whereIn('audience', ['all', 'students'])
                ->orWhere(fn ($class) => $class->where('audience', 'class')->whereIn('class_id', $classIds->all())))
            ->orderByDesc('published_at')->orderByDesc('id')->limit(5)
            ->get(['id', 'title', 'body', 'published_at'])->map(fn ($item): array => [
                'id' => (int) $item->id, 'title' => $item->title, 'detail' => $item->body ?? '',
                'date' => $item->published_at, 'isNew' => $item->published_at && CarbonImmutable::parse($item->published_at)->gte($today->subDays(7)),
            ])->values();

        $attendanceWeekRows = $classIds->isEmpty() ? collect() : DB::table('attendances')
            ->join('students as attendance_students', 'attendance_students.id', '=', 'attendances.student_id')
            ->where('attendances.tenant_id', $tenantId)->whereIn('attendances.class_id', $classIds->all())
            ->where('attendances.date', '>=', $today->startOfWeek()->toDateString())->where('attendances.date', '<', $today->endOfWeek()->addDay()->toDateString())
            ->where('attendance_students.tenant_id', $tenantId)
            ->when($branchId !== null, fn ($query) => $query->where('attendance_students.branch_id', $branchId))
            ->selectRaw('DATE(attendances.date) as day, attendances.status, COUNT(*) as total')->groupBy('day', 'attendances.status')->orderBy('day')->get()
            ->groupBy('day')->map(function ($rows, string $day): array {
                $counts = $rows->pluck('total', 'status')->map(fn (mixed $value): int => (int) $value);

                return ['day' => $day, 'total' => $counts->sum(), 'present' => $counts->get('present', 0),
                    'absent' => $counts->get('absent', 0), 'late' => $counts->get('late', 0), 'percent' => Rate::here($counts->all())];
            })->values();

        $topStudents = $classIds->isEmpty() ? collect() : DB::table('results as r')
            ->join('students as st', 'st.id', '=', 'r.student_id')->join('exams as e', 'e.id', '=', 'r.exam_id')
            ->join('subjects as s', 's.id', '=', 'r.subject_id')->where('r.tenant_id', $tenantId)->whereIn('e.class_id', $classIds->all())->whereNull('st.deleted_at')
            // Marks nobody has announced yet stay out.
            ->where('e.is_published', true)
            ->leftJoin('exam_subjects as es', fn ($join) => $join->on('es.exam_id', '=', 'r.exam_id')->on('es.subject_id', '=', 'r.subject_id'))
            ->when($branchId !== null, fn ($query) => $query->where('st.branch_id', $branchId))
            ->select('st.id', 'st.name')->selectRaw('SUM(r.marks_obtained) * 100.0 / NULLIF(SUM(COALESCE(es.total_marks, s.total_marks)), 0) as percent')
            ->groupBy('st.id', 'st.name')->orderByDesc('percent')->limit(5)->get()
            ->map(fn ($row): array => ['id' => (int) $row->id, 'name' => $row->name, 'percent' => round((float) $row->percent, 1)])->values();

        $parentMessages = $classIds->isEmpty() ? collect() : DB::table('parent_messages')
            ->leftJoin('students as message_students', 'message_students.id', '=', 'parent_messages.student_id')
            ->where('parent_messages.tenant_id', $tenantId)->whereIn('parent_messages.class_id', $classIds->all())
            ->where('parent_messages.direction', ParentMessageService::FROM_PARENT)
            ->when($branchId !== null, fn ($query) => $query->where(fn ($nested) => $nested->whereNull('parent_messages.student_id')->orWhere('message_students.branch_id', $branchId)))
            ->orderByDesc('parent_messages.created_at')->limit(4)
            ->get(['parent_messages.id', 'parent_messages.guardian_name', 'parent_messages.channel', 'parent_messages.subject', 'parent_messages.body', 'parent_messages.created_at', 'parent_messages.read_at', 'message_students.name as student'])->map(fn ($item): array => [
                'id' => (int) $item->id, 'guardian' => $item->guardian_name, 'channel' => $item->channel,
                'subject' => $item->subject, 'body' => $item->body, 'date' => $item->created_at,
                'student' => $item->student, 'isNew' => $item->read_at === null,
            ])->values();

        $hifzPending = $studentIds->isEmpty() ? collect() : DB::table('students as st')
            ->leftJoin('hifz_logs as h', fn ($join) => $join->on('h.student_id', '=', 'st.id')->whereDate('h.date', $today))
            ->where('st.tenant_id', $tenantId)->whereIn('st.id', $studentIds->all())->whereNull('h.id')
            // Only those who learn Hifz or Nazra have a lesson to write down.
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('student_hifz_enrollments as e')->whereColumn('e.student_id', 'st.id')
                ->where(fn ($program) => $program->where('e.hifz_program', true)->orWhere('e.nazra_program', true)))
            ->select('st.id', 'st.name')->orderBy('st.name')->get()->map(fn ($row): array => ['id' => (int) $row->id, 'name' => $row->name])->values();

        // Only when the madrasa has said below which percentage a student needs attention.
        $limits = app(AlertSettings::class)->all();
        $lowAttendance = $limits['low_percent'] === null || $studentIds->isEmpty() ? collect() : DB::table('attendances')
            ->where('tenant_id', $tenantId)->whereIn('student_id', $studentIds->all())
            ->where('date', '>', $today->subDays($limits['lookback_days'])->toDateString())->where('date', '<', $today->addDay()->toDateString())
            ->groupBy('student_id', 'status')->selectRaw('student_id, status, COUNT(*) as total')->get()->groupBy('student_id')
            ->map(fn ($rows): array => $rows->pluck('total', 'status')->map(fn (mixed $value): int => (int) $value)->all())
            ->filter(fn (array $counts): bool => array_sum($counts) >= $limits['low_min_sessions'])
            ->map(fn (array $counts): ?float => Rate::here($counts))
            ->filter(fn (?float $rate): bool => $rate !== null && $rate < $limits['low_percent'])->sort()->take(5);
        $lowNames = $lowAttendance->isEmpty() ? collect() : DB::table('students')->whereIn('id', $lowAttendance->keys())->pluck('name', 'id');
        $atRisk = $lowAttendance->map(fn (float $rate, int $id): array => ['id' => $id, 'name' => $lowNames[$id] ?? '', 'reason' => 'attendance', 'percent' => $rate])->values();

        $pendingLeaves = $studentIds->isEmpty() ? collect() : DB::table('leave_requests')
            ->join('students', 'students.id', '=', 'leave_requests.student_id')->where('leave_requests.tenant_id', $tenantId)
            ->whereIn('leave_requests.student_id', $studentIds->all())->where('leave_requests.status', 'pending')
            ->select('leave_requests.id', 'students.name as student_name', 'leave_requests.reason', 'leave_requests.from_date', 'leave_requests.to_date')
            ->orderBy('leave_requests.from_date')->get()->map(fn ($row): array => ['id' => (int) $row->id, 'studentName' => $row->student_name, 'reason' => $row->reason, 'fromDate' => $row->from_date, 'toDate' => $row->to_date])->values();

        $sessions = app(AttendanceSettings::class)->options();
        $clock = app(SessionClock::class);
        $session = $clock->current();
        $marked = $studentIds->isEmpty() ? collect() : DB::table('attendances')
            ->join('students', 'students.id', '=', 'attendances.student_id')
            ->where('attendances.tenant_id', $tenantId)->whereIn('attendances.student_id', $studentIds->all())->whereDate('attendances.date', $today)
            ->get(['students.class_id', 'attendances.student_id', 'attendances.session'])->groupBy('class_id');

        // The branch belongs in the join: a class without students is still the teacher's.
        $classes = $classIds->isEmpty() ? collect() : DB::table('classes as cl')
            ->leftJoin('students as st', function ($join) use ($tenantId, $branchId): void {
                $join->on('st.class_id', '=', 'cl.id')
                    ->where('st.tenant_id', $tenantId)
                    ->where('st.status', 'active')
                    ->whereNull('st.deleted_at');
                if ($branchId !== null) {
                    $join->where('st.branch_id', $branchId);
                }
            })
            ->where('cl.tenant_id', $tenantId)
            ->whereIn('cl.id', $classIds->all())
            ->select('cl.id', 'cl.name')
            ->selectRaw('COUNT(st.id) as student_count')
            ->groupBy('cl.id', 'cl.name')
            ->orderBy('cl.name')
            ->get()
            ->map(fn ($class): array => [
                'id' => (int) $class->id,
                'name' => $class->name,
                'studentCount' => (int) $class->student_count,
                // How far today's registers of this class are. A record for the whole day counts in each of them.
                'today' => array_values(array_map(fn (array $session): array => [
                    'key' => $session['key'], 'name' => $session['name'],
                    'marked' => $marked->get($class->id, collect())->whereIn('session', [$session['key'], AttendanceSettings::LEGACY])->unique('student_id')->count(),
                ], array_filter($sessions, fn (array $session): bool => $session['class_ids'] === [] || in_array((int) $class->id, $session['class_ids'], true)))),
            ])
            ->values();

        // Coming exams first, the nearest on top; then those held whose results are not out.
        $exams = $classIds->isEmpty() ? collect() : Exam::query()->notCancelled()
            ->where('is_published', false)->whereIn('class_id', $classIds->all())
            ->with('class:id,name,tenant_id')->get(['id', 'title', 'type', 'exam_date', 'class_id'])
            ->map(fn (Exam $exam): array => [
                'id' => (int) $exam->id, 'title' => $exam->title, 'type' => $exam->type,
                'className' => $exam->class?->name, 'date' => $exam->exam_date?->toDateString(),
                'held' => $exam->exam_date !== null && $exam->exam_date->toDateString() < $today->toDateString(),
            ])->toBase();
        $exams = $exams->where('held', false)->sortBy(fn (array $exam): string => $exam['date'] ?? '9999-12-31')
            ->concat($exams->where('held', true)->sortByDesc('date'))->take(6)->values();

        $studentRemarks = $studentIds->isEmpty() ? collect() : DB::table('student_remarks as r')
            ->join('students as st', 'st.id', '=', 'r.student_id')
            ->where('r.tenant_id', $tenantId)
            ->where('r.teacher_id', $teacherId)
            ->whereIn('r.student_id', $studentIds->all())
            ->orderByDesc('r.date')
            ->limit(5)
            ->get(['r.id', 'r.category', 'r.body', 'r.date', 'st.name as student_name'])
            ->map(fn ($remark): array => [
                'id' => (int) $remark->id,
                'studentName' => $remark->student_name,
                'category' => $remark->category,
                'body' => $remark->body,
                'date' => $remark->date,
            ])
            ->values();

        return [
            'kpis' => [
                'totalStudents' => $studentIds->count(), 'studentsTrend' => $studentsTrend,
                'classesToday' => $upcoming->count(), 'nextClass' => $upcoming->first()['subject'] ?? null,
                'nextClassTime' => $upcoming->first()['startsAt'] ?? null,
                'pendingHomework' => $pendingHomework,
                'attendanceToday' => $attendancePercent,
            ],
            'performance' => $performanceItems,
            'announcements' => $announcements,
            'upcoming' => $upcoming,
            'weeklyTimetable' => $schedule,
            'currentWeekday' => $today->dayOfWeek,
            'homeworkStatus' => $homework,
            'exams' => $exams,
            'attendanceWeek' => ['classes' => $classes, 'rows' => $attendanceWeekRows],
            // The register that is due now; none on a day off, or before it opens.
            'attendanceSession' => $session !== null && $clock->state($session) !== 'early' && $clock->dayOff($today->toDateString(), $branchId) === null ? $session['key'] : null,
            'attendanceDate' => $today->toDateString(),
            'dayOff' => $clock->dayOff($today->toDateString(), $branchId),
            'topStudents' => $topStudents,
            'parentMessages' => $parentMessages,
            'notifications' => $this->notifications($user, $tenantId),
            'hifzPending' => $hifzPending,
            'leavePending' => $pendingLeaves,
            'studentRemarks' => $studentRemarks,
            'atRisk' => $atRisk,
        ];
    }

    /** @return list<array{id: string, title: mixed, detail: mixed, date: string|null}> What this madrasa told this teacher and they have not seen. */
    private function notifications(User $user, int $tenantId): array
    {
        $unread = DatabaseNotification::on(PlatformDatabase::name())
            ->where('notifiable_type', $user->getMorphClass())->where('notifiable_id', $user->id)
            ->where('data->tenant_id', $tenantId)->whereNull('read_at')->latest()->limit(5)->get();

        return array_map(fn (DatabaseNotification $news): array => [
            'id' => $news->id,
            'title' => $news->data['title'] ?? '',
            'detail' => $news->data['message'] ?? '',
            'date' => $news->created_at?->toIso8601String(),
        ], array_values($unread->all()));
    }
}

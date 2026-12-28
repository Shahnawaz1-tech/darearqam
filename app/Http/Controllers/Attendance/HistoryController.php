<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Controller;
use App\Models\StaffAttendanceHistory;
use App\Models\StudentAttendanceHistory;
use App\Services\Attendance\AttendanceQuery;
use App\Services\Attendance\AttendanceSettings;
use App\Services\Attendance\Register;
use App\Support\StudentAccess;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Every change of attendance: what it was, what it became, who did it and why. */
class HistoryController extends Controller
{
    use AttendancePages;

    private const SOURCES = ['manual', 'qr', 'desk', 'offline', 'leave', 'correction', 'submission'];

    public function __construct(private readonly AttendanceQuery $query, private readonly StudentAccess $access, private readonly AttendanceSettings $settings) {}

    public function __invoke(Request $request): Response
    {
        $user = $this->user($request);
        $filters = $this->filters($request, 30);
        $people = $this->query->seesStaff($user) && $this->text($request, 'people', 10) === 'staff' ? 'staff' : 'students';
        $source = $this->text($request, 'source', 20);
        $source = in_array($source, self::SOURCES, true) ? $source : '';
        // By the day of the change: that is what somebody looks for here.
        $zone = $this->tenant()->timezone ?: 'Asia/Karachi';
        $period = [CarbonImmutable::parse($filters['from'], $zone)->utc(), CarbonImmutable::parse($filters['to'], $zone)->addDay()->utc()];
        $classIds = $this->query->classIds($user, $filters);
        $names = $this->settings->names();

        $history = $people === 'staff'
            ? StaffAttendanceHistory::query()->with(['user:id,name', 'changedBy:id,name'])->whereIn('user_id', $this->query->staff($user, $filters)->pluck('users.id'))
            : StudentAttendanceHistory::query()->with(['student:id,name,admission_number,roll_number,tenant_id', 'class:id,name,tenant_id', 'changedBy:id,name'])
                ->whereIn('student_id', $this->access->scopeStudents($user)
                    ->when($filters['student'] !== '', fn (Builder $query) => $query->where('students.id', (int) $filters['student']))
                    ->when($filters['branch'] !== '', fn (Builder $query) => $query->where('students.branch_id', (int) $filters['branch']))
                    ->when($filters['search'] !== '', fn (Builder $query) => Register::matching($query, $filters['search']))->select('students.id'))
                ->when($classIds !== null, fn (Builder $query) => $query->whereIn('class_id', $classIds));

        return Inertia::render('attendance/history', [
            'changes' => $history->where('created_at', '>=', $period[0])->where('created_at', '<', $period[1])
                ->when($source !== '', fn (Builder $query) => $query->where('source', $source))
                ->when($filters['status'] !== '', fn (Builder $query) => $query->where('new_status', $filters['status']))
                ->when($filters['session'] !== 'all', fn (Builder $query) => $query->where('session', $filters['session']))
                ->orderByDesc('id')->paginate(30)->withQueryString()
                ->through(fn (StudentAttendanceHistory|StaffAttendanceHistory $change): array => [
                    'id' => $change->id,
                    'name' => $change instanceof StudentAttendanceHistory ? $change->student?->name : $change->user?->name,
                    'number' => $change instanceof StudentAttendanceHistory ? ($change->student->admission_number ?? $change->student?->roll_number) : null,
                    'place' => $change instanceof StudentAttendanceHistory ? $change->class?->name : null,
                    'date' => $change->date->toDateString(),
                    'session' => $names[$change->session] ?? $change->session,
                    'from' => $change->previous_status, 'to' => $change->new_status,
                    'details' => $change->details, 'reason' => $change->reason, 'source' => $change->source,
                    'by' => $change->changedBy?->name, 'at' => $change->created_at?->toIso8601String(),
                ]),
            'filters' => [...$filters, 'people' => $people, 'source' => $source],
            'sources' => self::SOURCES,
            'sessions' => $this->settings->options(),
            'choices' => $this->choices($user),
            'seesStaff' => $this->query->seesStaff($user),
            'base' => $this->base($request),
        ]);
    }
}

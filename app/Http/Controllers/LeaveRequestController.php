<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Models\LeaveRequest;
use App\Models\StaffAttendance;
use App\Models\User;
use App\Services\Attendance\AttendanceSettings;
use App\Services\Attendance\MarkingRules;
use App\Services\Attendance\Register;
use App\Services\LeaveRequestService;
use App\Support\ClassAccess;
use App\Support\StudentAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Staff answer the leave of the students they may see; the office also answers the leave of staff. */
class LeaveRequestController extends Controller
{
    use ActsInMadrasa;

    private const STATUSES = ['pending', 'approved', 'rejected'];

    public function __construct(
        private readonly ClassAccess $classes,
        private readonly StudentAccess $students,
        private readonly LeaveRequestService $leaves,
        private readonly AttendanceSettings $settings,
        private readonly MarkingRules $rules,
    ) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in([...self::STATUSES, 'all'])],
            'class_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
            'people' => ['nullable', Rule::in(['students', 'staff'])],
        ]);
        $status = $filters['status'] ?? 'pending';
        $user = $request->user();
        $isTeacher = $request->routeIs('teacher.*');
        $ofStaff = ! $isTeacher && ($filters['people'] ?? 'students') === 'staff';

        $leaves = LeaveRequest::query()
            ->with(['student:id,name,class_id,section_id,tenant_id', 'student.class:id,name,tenant_id', 'student.section:id,name,tenant_id', 'user:id,name', 'requester:id,name', 'decider:id,name'])
            ->when($ofStaff,
                fn (Builder $query) => $query->whereIn('user_id', $this->staff($user, $filters['search'] ?? '')),
                fn (Builder $query) => $query->whereIn('student_id', $this->students->scopeStudents($user)
                    ->when($filters['class_id'] ?? null, fn (Builder $student, $classId) => $student->where('students.class_id', $classId))
                    ->when($filters['search'] ?? null, fn (Builder $student, string $search) => $student->where('students.name', 'like', $this->like($search)))
                    ->select('students.id')))
            ->when($status !== 'all', fn (Builder $query) => $query->where('status', $status))
            // Waiting requests: the nearest leave first. Answered ones: the latest first.
            ->when($status === 'pending', fn (Builder $query) => $query->orderBy('from_date'), fn (Builder $query) => $query->orderByDesc('from_date'))
            ->orderByDesc('id')
            ->paginate(20)->withQueryString()
            ->through(fn (LeaveRequest $leave): array => [
                ...$leave->forFamily(),
                'student' => $leave->student->name ?? $leave->user?->name,
                'className' => $leave->student?->class?->name,
                'section' => $leave->student?->section?->name,
                'requestedBy' => $leave->requester?->name,
                'askedAt' => $leave->created_at?->toIso8601String(),
                'decidedBy' => $leave->decider?->name,
                'days' => (int) $leave->from_date->diffInDays($leave->to_date) + 1,
                'canAnswer' => $leave->user_id !== $user->id && (! $isTeacher || $this->settings->all()['leave_by_teachers']),
                // Only the office may change what was handed in.
                'handedIn' => $isTeacher || $leave->status === 'rejected' ? 0 : $this->leaves->handedIn($leave),
            ]);

        return Inertia::render('leave/index', [
            'leaves' => $leaves,
            'classes' => $this->classes->query($user)->active()->orderBy('name')->get(['id', 'name']),
            'filters' => [
                'status' => $status,
                'class_id' => isset($filters['class_id']) ? (string) $filters['class_id'] : '',
                'search' => $filters['search'] ?? '',
                'people' => $ofStaff ? 'staff' : 'students',
            ],
            'waiting' => $isTeacher ? null : [
                'students' => LeaveRequest::query()->where('status', 'pending')->whereIn('student_id', $this->students->scopeStudents($user)->select('students.id'))->count(),
                'staff' => LeaveRequest::query()->where('status', 'pending')->whereIn('user_id', $this->staff($user))->count(),
            ],
            'base' => $isTeacher ? '/teacher/leave-requests' : '/admin/leave-requests',
        ]);
    }

    public function update(Request $request, LeaveRequest $leave): RedirectResponse
    {
        abort_unless($this->mayAnswer($this->user($request), $leave) && ($leave->user_id === null || ! $request->routeIs('teacher.*')), 403);
        abort_unless($this->rules->isOffice($this->user($request)) || $this->settings->all()['leave_by_teachers'], 403);
        $data = $request->validate([
            'status' => ['required', Rule::in(['approved', 'rejected'])],
            'note' => ['nullable', 'string', 'max:1000'],
            'correct_handed_in' => ['nullable', 'boolean'],
        ]);
        $corrects = $request->boolean('correct_handed_in');
        abort_if($corrects && ! $this->rules->isOffice($this->user($request)), 403);
        $result = $this->leaves->answer($this->tenant(), $leave, $this->user($request), $data['status'], $data['note'] ?? null, $corrects);

        return back()->with('success', implode(' ', array_filter([
            $data['status'] === 'approved' ? __('Leave approved.') : __('Leave refused.'),
            $result['changed'] === 0 ? null : trans_choice(':count saved attendance record was changed.|:count saved attendance records were changed.', $result['changed'], ['count' => $result['changed']]),
            $result['handed_in'] === 0 ? null : trans_choice(':count absence is in a register that was handed in. It was not changed.|:count absences are in registers that were handed in. They were not changed.', $result['handed_in'], ['count' => $result['handed_in']]),
            $result['left'] === 0 ? null : trans_choice(':count record still says leave. Check it in the register.|:count records still say leave. Check them in the register.', $result['left'], ['count' => $result['left']]),
        ])));
    }

    /** The paper sent with a request: for those who answer it, the person, the student and the parents. */
    public function document(Request $request, LeaveRequest $leave): StreamedResponse
    {
        $user = $this->user($request);
        $isOwn = $leave->user_id === $user->id || $leave->requested_by === $user->id
            || ($leave->student !== null && ($leave->student->user_id === $user->id || $leave->student->guardians()->where('user_id', $user->id)->exists()));
        abort_unless($isOwn || $this->mayAnswer($user, $leave), 403);
        $path = (string) $leave->document_path;
        abort_unless(str_starts_with($path, "tenants/{$leave->tenant_id}/leave/") && Storage::disk('private')->exists($path), 404);

        return Storage::disk('private')->download($path, (string) $leave->document_name, [
            'Cache-Control' => 'private, no-store, max-age=0', 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => 'sandbox',
        ]);
    }

    private function mayAnswer(User $user, LeaveRequest $leave): bool
    {
        return $leave->user_id === null
            ? $this->students->scopeStudents($user)->whereKey($leave->student_id)->exists() && Gate::forUser($user)->allows('manageAttendance', $leave->student)
            // Nobody approves the own leave.
            : $leave->user_id !== $user->id && in_array($leave->user_id, $this->staff($user), true);
    }

    /** @return list<int> The teachers and staff whose leave this person answers. */
    private function staff(User $user, string $search = ''): array
    {
        return Gate::forUser($user)->denies('viewAny', StaffAttendance::class) ? []
            : array_values(Register::people($this->tenant(), search: $search, branchId: $this->students->branchLimit($user))->pluck('users.id')->map(fn (mixed $value): int => (int) $value)->all());
    }
}

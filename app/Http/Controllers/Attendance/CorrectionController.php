<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\CorrectionRequest;
use App\Models\AttendanceCorrection;
use App\Models\StaffAttendance;
use App\Models\Student;
use App\Models\User;
use App\Services\Attendance\AttendanceSettings;
use App\Services\Attendance\Corrections;
use App\Services\Attendance\MarkingRules;
use App\Services\Attendance\Register;
use App\Support\BranchMembership;
use App\Support\StudentAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Corrections: a teacher asks, the office answers. */
class CorrectionController extends Controller
{
    use AttendancePages;

    public function __construct(
        private readonly Corrections $corrections,
        private readonly AttendanceSettings $settings,
        private readonly MarkingRules $rules,
        private readonly StudentAccess $access,
    ) {}

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $isOffice = $this->rules->isOffice($user);
        $status = $this->text($request, 'status', 10);
        $status = in_array($status, [...AttendanceCorrection::STATUSES, 'all'], true) ? $status : 'pending';
        $people = $isOffice && in_array($this->text($request, 'people', 10), ['students', 'staff'], true) ? $this->text($request, 'people', 10) : '';
        $search = $this->text($request, 'search');
        $names = $this->settings->names();

        $visible = $this->visible($user, $isOffice);
        $corrections = (clone $visible)
            ->with(['student:id,name,admission_number,roll_number,section_id,branch_id,tenant_id', 'student.section:id,name,tenant_id', 'user:id,name', 'class:id,name,tenant_id', 'requester:id,name', 'decider:id,name'])
            ->when($status !== 'all', fn (Builder $query) => $query->where('status', $status))
            ->when($people !== '', fn (Builder $query) => $query->whereNotNull($people === 'staff' ? 'user_id' : 'student_id'))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->whereHas('student', fn (Builder $student) => $student->where('name', 'like', $this->like($search))->orWhere('admission_number', 'like', $this->like($search)))
                ->orWhereHas('user', fn (Builder $person) => $person->where('name', 'like', $this->like($search)))))
            ->orderByDesc('id')->paginate(20)->withQueryString()
            ->through(fn (AttendanceCorrection $correction): array => [
                'id' => $correction->id,
                'kind' => $correction->user_id === null ? 'student' : 'staff',
                'name' => $correction->student->name ?? $correction->user?->name,
                'number' => $correction->student->admission_number ?? $correction->student?->roll_number,
                'place' => implode(' · ', array_filter([$correction->class?->name, $correction->student?->section?->name])),
                'date' => $correction->date->toDateString(),
                'session' => $names[$correction->session] ?? $correction->session,
                'from' => $correction->current_status,
                'to' => $correction->requested_status,
                'check_in' => $correction->check_in === null ? null : substr($correction->check_in, 0, 5),
                'check_out' => $correction->check_out === null ? null : substr($correction->check_out, 0, 5),
                'reason' => $correction->reason,
                'status' => $correction->status,
                'requested_by' => $correction->requester?->name,
                'requested_at' => $correction->created_at?->toIso8601String(),
                'decided_by' => $correction->decider?->name,
                'decided_at' => $correction->decided_at?->toIso8601String(),
                'note' => $correction->decision_note,
                'can_decide' => $correction->status === 'pending' && $user->can('decide', $correction),
                'can_withdraw' => $correction->status === 'pending' && $user->can('withdraw', $correction),
            ]);

        return Inertia::render('attendance/corrections', [
            'corrections' => $corrections,
            'waiting' => (clone $visible)->where('status', 'pending')->count(),
            'filters' => ['status' => $status, 'people' => $people, 'search' => $search],
            'isOffice' => $isOffice,
            'base' => $this->base($request),
        ]);
    }

    public function store(CorrectionRequest $request): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($this->rules->isOffice($user) || $this->settings->all()['teacher_corrections'], 403);
        $this->corrections->ask($user, $this->person($request, $user), $request->change());

        return back()->with('success', __('The correction was sent to the office.'));
    }

    public function update(Request $request, AttendanceCorrection $correction): RedirectResponse
    {
        Gate::authorize('decide', $correction);
        $data = $request->validate([
            'approve' => ['required', 'boolean'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $this->corrections->answer($this->tenant(), $correction, $this->user($request), $request->boolean('approve'), $data['note'] ?? null);

        return back()->with('success', $request->boolean('approve') ? __('Approved. The attendance is changed.') : __('The correction is refused. Nothing was changed.'));
    }

    public function destroy(AttendanceCorrection $correction): RedirectResponse
    {
        Gate::authorize('withdraw', $correction);
        $removed = AttendanceCorrection::query()->whereKey($correction->id)->where('status', 'pending')->delete();
        $this->refuseIf($removed === 0, __('This correction has already been answered.'));

        return back()->with('success', __('The correction is taken back.'));
    }

    /** A student the person may mark, a staff member of the office's branch, or the person alone. */
    private function person(CorrectionRequest $request, User $user): Student|User
    {
        if ($request->filled('student_id')) {
            $student = $this->access->scopeStudents($user)->findOrFail($request->integer('student_id'));
            Gate::authorize('manageAttendance', $student);

            return $student;
        }
        $userId = $request->filled('user_id') ? $request->integer('user_id') : $user->id;
        abort_unless($userId === $user->id || Gate::allows('create', StaffAttendance::class), 403);

        return Register::people($this->tenant(), branchId: $userId === $user->id ? null : $this->access->branchLimit($user))->whereKey($userId)->firstOrFail();
    }

    /** @return Builder<AttendanceCorrection> The office sees those of its people, a teacher the own ones. */
    private function visible(User $user, bool $isOffice): Builder
    {
        $branchId = $this->access->branchLimit($user);

        return AttendanceCorrection::query()
            ->when(! $isOffice, fn (Builder $query) => $query->where('requested_by', $user->id))
            ->when($isOffice && $branchId !== null, fn (Builder $query) => $query->where(fn (Builder $own) => $own
                ->whereIn('student_id', $this->access->scopeStudents($user)->select('students.id'))
                ->orWhere(fn (Builder $staff) => app(BranchMembership::class)->limit($staff->whereNotNull('user_id'), (int) $branchId, 'attendance_corrections.user_id'))));
    }
}

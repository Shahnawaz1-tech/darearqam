<?php

namespace App\Http\Controllers;

use App\Models\LeaveRequest;
use App\Support\ClassAccess;
use App\Support\StudentAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Staff answer the leave requests of the students they may see. */
class LeaveRequestController extends Controller
{
    private const STATUSES = ['pending', 'approved', 'rejected'];

    public function __construct(
        private readonly ClassAccess $classes,
        private readonly StudentAccess $students,
    ) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in([...self::STATUSES, 'all'])],
            'class_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $status = $filters['status'] ?? 'pending';
        $user = $request->user();
        $students = $this->students->scopeStudents($user)
            ->when($filters['class_id'] ?? null, fn (Builder $query, $classId) => $query->where('students.class_id', $classId))
            ->when($filters['search'] ?? null, fn (Builder $query, string $search) => $query->where('students.name', 'like', '%'.$search.'%'));

        $leaves = LeaveRequest::query()
            ->with(['student:id,name,class_id,section_id,tenant_id', 'student.class:id,name,tenant_id', 'student.section:id,name,tenant_id', 'requester:id,name', 'decider:id,name'])
            ->whereIn('student_id', $students->select('students.id'))
            ->when($status !== 'all', fn (Builder $query) => $query->where('status', $status))
            // Waiting requests: the nearest leave first. Answered ones: the latest first.
            ->when($status === 'pending', fn (Builder $query) => $query->orderBy('from_date'), fn (Builder $query) => $query->orderByDesc('from_date'))
            ->orderByDesc('id')
            ->paginate(20)->withQueryString()
            ->through(fn (LeaveRequest $leave): array => [
                ...$leave->forFamily(),
                'student' => $leave->student?->name,
                'className' => $leave->student?->class?->name,
                'section' => $leave->student?->section?->name,
                'requestedBy' => $leave->requester?->name,
                'askedAt' => $leave->created_at?->toIso8601String(),
                'decidedBy' => $leave->decider?->name,
                'days' => (int) $leave->from_date->diffInDays($leave->to_date) + 1,
            ]);

        return Inertia::render('leave/index', [
            'leaves' => $leaves,
            'classes' => $this->classes->query($user)->active()->orderBy('name')->get(['id', 'name']),
            'filters' => [
                'status' => $status,
                'class_id' => isset($filters['class_id']) ? (string) $filters['class_id'] : '',
                'search' => $filters['search'] ?? '',
            ],
            'base' => $request->routeIs('teacher.*') ? '/teacher/leave-requests' : '/admin/leave-requests',
        ]);
    }

    public function update(Request $request, LeaveRequest $leave): RedirectResponse
    {
        abort_unless($this->students->scopeStudents($request->user())->whereKey($leave->student_id)->exists(), 403);
        $data = $request->validate([
            'status' => ['required', Rule::in(['approved', 'rejected'])],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $leave->update([
            'status' => $data['status'],
            'decision_note' => $data['note'] ?? null,
            'decided_by' => $request->user()->id,
            'decided_at' => now(),
        ]);

        return back()->with('success', $data['status'] === 'approved' ? __('Leave approved.') : __('Leave refused.'));
    }
}

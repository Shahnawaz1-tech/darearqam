<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\StaffRegisterRequest;
use App\Models\StaffAttendance;
use App\Services\Attendance\MarkingRules;
use App\Services\AttendanceService;
use App\Support\StudentAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class StaffAttendanceController extends Controller
{
    use ActsInMadrasa;

    public function __construct(private readonly AttendanceService $service, private readonly MarkingRules $rules, private readonly StudentAccess $access) {}

    public function store(StaffRegisterRequest $request): RedirectResponse
    {
        $user = $this->user($request);
        $data = $request->validated();
        $session = $request->attendanceSession();
        $entries = array_map(fn (array $entry): array => [...$entry, 'status' => $entry['status'] ?? null], $data['attendance']);
        $this->rules->check($user, $data['date'], $this->access->branchLimit($user));
        $this->rules->checkReason(StaffAttendance::class, 'user_id', $entries, $data['date'], $session, $data['reason'] ?? null);
        $this->service->saveStaffAttendance($this->tenant(), $data['date'], $session, $entries, $user->id, ['reason' => $data['reason'] ?? null]);

        return back()->with('success', __('Staff attendance saved.'));
    }

    public function destroy(Request $request, StaffAttendance $staffAttendance): RedirectResponse
    {
        Gate::authorize('delete', $staffAttendance);
        $user = $this->user($request);
        $this->rules->check($user, $staffAttendance->date->toDateString(), $this->access->branchLimit($user));
        $this->service->removeStaffAttendance($staffAttendance, $user->id, $request->string('reason')->limit(500, '')->toString() ?: null);

        return back()->with('success', __('Staff attendance record deleted.'));
    }
}

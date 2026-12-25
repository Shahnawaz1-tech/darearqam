<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Student\LeaveRequestForm;
use App\Models\AttendanceCorrection;
use App\Models\LeaveRequest;
use App\Models\StaffAttendance;
use App\Services\Attendance\AttendanceSettings;
use App\Services\Attendance\Days;
use App\Services\AttendanceService;
use App\Services\LeaveRequestService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** A teacher or staff member: the own attendance and the own leave. */
class MyAttendanceController extends Controller
{
    use AttendancePages;

    public function __construct(private readonly AttendanceSettings $settings, private readonly LeaveRequestService $leaves) {}

    public function index(Request $request, AttendanceService $attendance): Response
    {
        $user = $this->user($request);
        $month = $this->day(new Request(['day' => $this->text($request, 'month', 7).'-01']), 'day') ?? $this->today()->startOfMonth()->toDateString();
        $names = $this->settings->names();
        $records = Days::between(StaffAttendance::query(), 'date', $month, CarbonImmutable::parse($month)->endOfMonth()->toDateString())
            ->where('user_id', $user->id)->orderByDesc('date')->orderByDesc('id')->get();
        $corrections = AttendanceCorrection::query()->where('user_id', $user->id)->orderByDesc('id')->limit(20)->get();

        return Inertia::render('staff/attendance', [
            'month' => substr($month, 0, 7),
            'thisMonth' => $this->today()->format('Y-m'),
            'today' => $this->today()->toDateString(),
            'summary' => $attendance->summarize($records->pluck('status')),
            'records' => $records->map(fn (StaffAttendance $record): array => [
                'id' => $record->id, 'date' => $record->date->toDateString(), 'session' => $record->session, 'session_name' => $names[$record->session] ?? $record->session,
                'status' => $record->status, 'note' => $record->note,
                'check_in' => $record->check_in === null ? null : substr($record->check_in, 0, 5), 'check_out' => $record->check_out === null ? null : substr($record->check_out, 0, 5),
            ])->values(),
            'leave' => LeaveRequest::query()->where('user_id', $user->id)->orderByDesc('id')->limit(20)->get()->map(fn (LeaveRequest $leave): array => $leave->forFamily())->values(),
            'corrections' => $corrections->map(fn (AttendanceCorrection $correction): array => [
                'id' => $correction->id, 'date' => $correction->date->toDateString(), 'session' => $names[$correction->session] ?? $correction->session,
                'from' => $correction->current_status, 'to' => $correction->requested_status, 'reason' => $correction->reason,
                'status' => $correction->status, 'note' => $correction->decision_note,
            ])->values(),
            'sessions' => $this->settings->options(),
            'mayAskCorrection' => $this->settings->all()['teacher_corrections'],
        ]);
    }

    public function askLeave(LeaveRequestForm $request): RedirectResponse
    {
        $user = $this->user($request);
        $this->leaves->askForStaff($user, $user, $request->validated());

        return back()->with('success', __('Your leave request was sent.'));
    }

    public function withdrawLeave(Request $request, LeaveRequest $leave): RedirectResponse
    {
        abort_unless($leave->user_id === $this->user($request)->id, 404);
        $this->leaves->withdraw($leave);

        return back()->with('success', __('Leave request taken back.'));
    }
}

<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Models\Hostel;
use App\Models\HostelPrayerAttendance;
use App\Models\HostelPrayerChange;
use App\Models\HostelResidency;
use App\Support\HostelAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class HostelPrayerAttendanceController extends Controller
{
    use ActsInMadrasa;

    public function __construct(private readonly HostelAccess $access) {}

    public function show(Request $request, Hostel $hostel): Response
    {
        $this->access->authorizeOpen($this->user($request), $hostel);
        $data = $request->validate([
            'day' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.$this->today()->toDateString()],
            'prayer' => ['nullable', Rule::in(HostelPrayerAttendance::PRAYERS)],
        ]);
        $day = $data['day'] ?? $this->today()->toDateString();
        $prayer = $data['prayer'] ?? 'fajr';
        $marks = HostelPrayerAttendance::query()->where('hostel_id', $hostel->id)->whereDate('day', $day)
            ->where('prayer', $prayer)->with('changes')->get()->keyBy('student_id');

        return Inertia::render('hostel/prayer-attendance', [
            'hostel' => ['id' => $hostel->id, 'name' => $hostel->name],
            'day' => $day, 'today' => $this->today()->toDateString(), 'prayer' => $prayer,
            'rows' => $this->residents($hostel, $day)->with('student:id,name,admission_number,deleted_at')
                ->get()->map(function (HostelResidency $stay) use ($marks): array {
                    $mark = $marks->get($stay->student_id);

                    return [
                        'studentId' => $stay->student_id, 'name' => $stay->student?->name,
                        'number' => $stay->student?->admission_number, 'status' => $mark?->status,
                        'by' => $mark?->recorded_by_name,
                        'changes' => $mark?->changes->map(fn (HostelPrayerChange $change): array => [
                            'status' => $change->old_status, 'by' => $change->changed_by_name,
                            'at' => $change->created_at->toIso8601String(),
                        ])->values() ?? [],
                    ];
                })->values(),
        ]);
    }

    public function store(Request $request, Hostel $hostel): RedirectResponse
    {
        $user = $this->user($request);
        $this->access->authorizeOpen($user, $hostel);
        $data = $request->validate([
            'day' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.$this->today()->toDateString()],
            'prayer' => ['required', Rule::in(HostelPrayerAttendance::PRAYERS)],
            'marks' => ['required', 'array', 'min:1', 'max:1000'],
            'marks.*.student_id' => ['required', 'integer', 'distinct'],
            'marks.*.status' => ['required', Rule::in(HostelPrayerAttendance::STATUSES)],
        ]);

        DB::transaction(function () use ($hostel, $user, $data): void {
            $residents = $this->residents($hostel, $data['day'])->lockForUpdate()->pluck('student_id')->flip();
            foreach ($data['marks'] as $mark) {
                $student = (int) $mark['student_id'];
                if (! $residents->has($student)) {
                    throw ValidationException::withMessages(['marks' => __('This student did not live here on that day.')]);
                }
                $record = HostelPrayerAttendance::query()->where('student_id', $student)
                    ->whereDate('day', $data['day'])->where('prayer', $data['prayer'])->lockForUpdate()->first();
                if ($record !== null && (int) $record->hostel_id !== (int) $hostel->id) {
                    throw ValidationException::withMessages(['marks' => __('This prayer was recorded in another hostel.')]);
                }
                if ($record === null) {
                    HostelPrayerAttendance::create([
                        'hostel_id' => $hostel->id, 'student_id' => $student, 'day' => $data['day'],
                        'prayer' => $data['prayer'], 'status' => $mark['status'], 'recorded_by_name' => $user->name,
                    ]);
                } elseif ($record->status !== $mark['status']) {
                    HostelPrayerChange::create([
                        'attendance_id' => $record->id, 'old_status' => $record->status, 'changed_by_name' => $user->name,
                    ]);
                    $record->update(['status' => $mark['status'], 'recorded_by_name' => $user->name]);
                }
            }
        });

        return back()->with('success', __('Prayer attendance saved.'));
    }

    /** @return Builder<HostelResidency> */
    private function residents(Hostel $hostel, string $day): Builder
    {
        return HostelResidency::query()->where('hostel_id', $hostel->id)->whereDate('joined_on', '<=', $day)
            ->where(fn (Builder $query) => $query->whereNull('left_on')->orWhereDate('left_on', '>', $day));
    }
}

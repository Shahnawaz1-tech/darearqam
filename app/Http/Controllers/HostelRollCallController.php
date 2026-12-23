<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Models\Hostel;
use App\Models\HostelResidency;
use App\Models\HostelRollCall;
use App\Models\User;
use App\Support\HostelAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Where each resident is at night. A correction keeps what was there before. */
class HostelRollCallController extends Controller
{
    use ActsInMadrasa;

    public function __construct(private readonly HostelAccess $access) {}

    public function show(Request $request, Hostel $hostel): Response
    {
        $user = $this->user($request);
        $this->access->authorizeOpen($user, $hostel);
        $night = $this->night($request->query('night'));
        $marks = HostelRollCall::query()->where('hostel_id', $hostel->id)->whereDate('night', $night)
            ->withCount('changes')->get()->keyBy('student_id');

        return Inertia::render('hostel/roll-call', [
            'hostel' => ['id' => $hostel->id, 'name' => $hostel->name],
            'night' => $night,
            'today' => $this->today()->toDateString(),
            'rows' => $this->residents($hostel, $night)->map(function (HostelResidency $stay) use ($marks): array {
                $mark = $marks->get($stay->student_id);

                return [
                    'studentId' => $stay->student_id,
                    'name' => (string) $stay->student?->name,
                    'number' => $stay->student->admission_number ?? $stay->student?->roll_number,
                    'room' => (string) $stay->room?->name,
                    'status' => $mark?->status,
                    'note' => $mark?->note,
                    'by' => $mark?->recorded_by_name,
                    'corrected' => (int) $mark?->getAttribute('changes_count') > 0,
                ];
            })->values(),
        ]);
    }

    public function store(Request $request, Hostel $hostel): RedirectResponse
    {
        $user = $this->user($request);
        $this->access->authorizeOpen($user, $hostel);
        $data = $request->validate([
            'night' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.$this->today()->toDateString()],
            'marks' => ['required', 'array', 'min:1', 'max:1000'],
            'marks.*.student_id' => ['required', 'integer', 'distinct'],
            'marks.*.status' => ['required', Rule::in(HostelRollCall::STATUSES)],
            'marks.*.note' => ['nullable', 'string', 'max:255'],
        ]);
        $this->save($hostel, $data['night'], array_values($data['marks']), $user);

        return back()->with('success', __('Roll call saved.'));
    }

    /** @param list<array{student_id: int|string, status: string, note?: string|null}> $marks */
    private function save(Hostel $hostel, string $night, array $marks, User $user): void
    {
        DB::transaction(function () use ($hostel, $night, $marks, $user): void {
            $residents = $this->residents($hostel, $night)->pluck('student_id')->flip();
            foreach ($marks as $mark) {
                $studentId = (int) $mark['student_id'];
                if (! $residents->has($studentId)) {
                    throw ValidationException::withMessages(['marks' => __('One of these students did not live here that night.')]);
                }
                $note = $mark['note'] ?? null;
                $row = HostelRollCall::query()->where('student_id', $studentId)->whereDate('night', $night)->lockForUpdate()->first();
                if ($row === null) {
                    HostelRollCall::create([
                        'hostel_id' => $hostel->id, 'student_id' => $studentId, 'night' => $night,
                        'status' => $mark['status'], 'note' => $note, 'recorded_by_name' => $user->name,
                    ]);
                } elseif ($row->hostel_id !== $hostel->id) {
                    throw ValidationException::withMessages(['marks' => __('This student was marked in another hostel that night.')]);
                } elseif ($row->status !== $mark['status'] || $row->note !== $note) {
                    $row->changes()->save($row->changes()->make([
                        'old_status' => $row->status, 'old_note' => $row->note, 'changed_by_name' => $user->name,
                    ]));
                    $row->update(['status' => $mark['status'], 'note' => $note, 'recorded_by_name' => $user->name]);
                }
            }
        });
    }

    /**
     * Who lived here on that night: moved in by then and not yet out.
     *
     * @return Collection<int, HostelResidency>
     */
    private function residents(Hostel $hostel, string $night): Collection
    {
        return HostelResidency::query()->where('hostel_id', $hostel->id)
            ->whereDate('joined_on', '<=', $night)
            ->where(fn (Builder $query) => $query->whereNull('left_on')->orWhereDate('left_on', '>', $night))
            ->with(['student:id,name,admission_number,roll_number,deleted_at', 'room:id,name'])
            ->get()->sortBy([fn (HostelResidency $a, HostelResidency $b): int => strnatcasecmp((string) $a->room?->name, (string) $b->room?->name)
                ?: strnatcasecmp((string) $a->student?->name, (string) $b->student?->name)])->values();
    }

    private function night(mixed $value): string
    {
        $today = $this->today()->toDateString();

        return is_string($value) && preg_match('/^20\d{2}-\d{2}-\d{2}$/', $value) === 1 && $value <= $today ? $value : $today;
    }
}

<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Models\Hostel;
use App\Models\HostelHealthVisit;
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

class HostelHealthVisitController extends Controller
{
    use ActsInMadrasa;

    public function __construct(private readonly HostelAccess $access) {}

    public function show(Request $request, Hostel $hostel): Response
    {
        $this->access->authorizeOpen($this->user($request), $hostel);
        $pending = $request->query('pending') === '1';

        return Inertia::render('hostel/health-visits', [
            'hostel' => ['id' => $hostel->id, 'name' => $hostel->name],
            'today' => $this->today()->toDateString(), 'pending' => $pending,
            'residents' => HostelResidency::query()->current()->where('hostel_id', $hostel->id)
                ->with('student:id,name,admission_number,deleted_at')->get()
                ->filter(fn (HostelResidency $stay): bool => $stay->student !== null && ! $stay->student->trashed())
                ->map(fn (HostelResidency $stay): array => [
                    'id' => $stay->student_id, 'name' => $stay->student->name, 'number' => $stay->student->admission_number,
                ])->values(),
            'visits' => HostelHealthVisit::query()->where('hostel_id', $hostel->id)->with('student:id,name,deleted_at')
                ->when($pending, fn (Builder $query) => $query->whereNotNull('follow_up_on')->whereNull('completed_on'))
                ->orderByDesc('visited_on')->orderByDesc('id')->paginate(20)->withQueryString()
                ->through(fn (HostelHealthVisit $visit): array => [
                    'id' => $visit->id, 'student' => $visit->student?->name, 'category' => $visit->category,
                    'visitedOn' => $visit->visited_on->toDateString(), 'followUpOn' => $visit->follow_up_on?->toDateString(),
                    'completedOn' => $visit->completed_on?->toDateString(), 'recordedBy' => $visit->recorded_by_name,
                    'completedBy' => $visit->completed_by_name,
                ]),
        ]);
    }

    public function store(Request $request, Hostel $hostel): RedirectResponse
    {
        $user = $this->user($request);
        $this->access->authorizeOpen($user, $hostel);
        $data = $request->validate([
            'student_id' => ['required', 'integer'],
            'visited_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.$this->today()->toDateString()],
            'category' => ['required', Rule::in(HostelHealthVisit::CATEGORIES)],
            'follow_up_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:visited_on'],
        ]);

        DB::transaction(function () use ($hostel, $user, $data): void {
            $stay = HostelResidency::query()->where('hostel_id', $hostel->id)->where('student_id', $data['student_id'])
                ->whereDate('joined_on', '<=', $data['visited_on'])
                ->where(fn (Builder $query) => $query->whereNull('left_on')->orWhereDate('left_on', '>', $data['visited_on']))
                ->lockForUpdate()->first();
            if ($stay === null) {
                throw ValidationException::withMessages(['student_id' => __('This student did not live here on that day.')]);
            }
            HostelHealthVisit::create([...$data, 'hostel_id' => $hostel->id, 'recorded_by_name' => $user->name]);
        });

        return back()->with('success', __('Health visit recorded.'));
    }

    public function complete(Request $request, Hostel $hostel, int $visit): RedirectResponse
    {
        $user = $this->user($request);
        $this->access->authorizeOpen($user, $hostel);
        DB::transaction(function () use ($hostel, $visit, $user): void {
            $record = HostelHealthVisit::query()->where('hostel_id', $hostel->id)->lockForUpdate()->findOrFail($visit);
            if ($record->follow_up_on !== null && $record->completed_on === null) {
                $record->update(['completed_on' => $this->today()->toDateString(), 'completed_by_name' => $user->name]);
            }
        });

        return back()->with('success', __('Health follow-up completed.'));
    }
}

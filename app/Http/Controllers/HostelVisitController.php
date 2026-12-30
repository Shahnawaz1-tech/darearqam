<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Models\Hostel;
use App\Models\HostelResidency;
use App\Models\HostelVisit;
use App\Support\HostelAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class HostelVisitController extends Controller
{
    use ActsInMadrasa;

    public function __construct(private readonly HostelAccess $access) {}

    public function show(Request $request, Hostel $hostel): Response
    {
        $this->access->authorizeOpen($this->user($request), $hostel);
        $present = $request->query('present') === '1';

        return Inertia::render('hostel/visits', [
            'hostel' => ['id' => $hostel->id, 'name' => $hostel->name],
            'present' => $present,
            'residents' => HostelResidency::query()->current()->where('hostel_id', $hostel->id)
                ->with('student:id,name,admission_number,deleted_at')->get()
                ->filter(fn (HostelResidency $stay): bool => $stay->student !== null && ! $stay->student->trashed())
                ->map(fn (HostelResidency $stay): array => [
                    'id' => $stay->student_id, 'name' => $stay->student->name,
                    'number' => $stay->student->admission_number,
                ])->values(),
            'visits' => HostelVisit::query()->where('hostel_id', $hostel->id)->with('student:id,name,deleted_at')
                ->when($present, fn (Builder $query) => $query->whereNull('departed_at'))
                ->orderByDesc('arrived_at')->orderByDesc('id')->paginate(20)->withQueryString()
                ->through(fn (HostelVisit $visit): array => [
                    'id' => $visit->id, 'visitor' => $visit->visitor_name, 'relationship' => $visit->relationship,
                    'student' => $visit->student?->name, 'arrivedAt' => $visit->arrived_at->toIso8601String(),
                    'departedAt' => $visit->departed_at?->toIso8601String(),
                    'recordedBy' => $visit->recorded_by_name, 'departureBy' => $visit->departure_by_name,
                ]),
        ]);
    }

    public function store(Request $request, Hostel $hostel): RedirectResponse
    {
        $user = $this->user($request);
        $this->access->authorizeOpen($user, $hostel);
        $data = $request->validate([
            'student_id' => ['required', 'integer'],
            'visitor_name' => ['required', 'string', 'max:100'],
            'relationship' => ['required', 'string', 'max:80'],
        ]);

        DB::transaction(function () use ($hostel, $user, $data): void {
            $stay = HostelResidency::query()->current()->where('hostel_id', $hostel->id)
                ->where('student_id', $data['student_id'])->lockForUpdate()->first();
            if ($stay === null || ! $stay->student()->whereNull('students.deleted_at')->exists()) {
                throw ValidationException::withMessages(['student_id' => __('This student does not currently live here.')]);
            }
            HostelVisit::create([...$data, 'hostel_id' => $hostel->id, 'arrived_at' => now(), 'recorded_by_name' => $user->name]);
        });

        return back()->with('success', __('Visitor arrival recorded.'));
    }

    public function departed(Request $request, Hostel $hostel, int $visit): RedirectResponse
    {
        $user = $this->user($request);
        $this->access->authorizeOpen($user, $hostel);
        DB::transaction(function () use ($hostel, $visit, $user): void {
            $record = HostelVisit::query()->where('hostel_id', $hostel->id)->lockForUpdate()->findOrFail($visit);
            if ($record->departed_at === null) {
                $record->update(['departed_at' => now(), 'departure_by_name' => $user->name]);
            }
        });

        return back()->with('success', __('Visitor departure recorded.'));
    }
}

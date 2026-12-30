<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Models\Hostel;
use App\Models\HostelGatePass;
use App\Models\HostelResidency;
use App\Support\HostelAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class HostelGatePassController extends Controller
{
    use ActsInMadrasa;

    public function __construct(private readonly HostelAccess $access) {}

    public function show(Request $request, Hostel $hostel): Response
    {
        $this->access->authorizeOpen($this->user($request), $hostel);
        $onlyOpen = $request->query('open') === '1';
        $residents = HostelResidency::query()->current()->where('hostel_id', $hostel->id)
            ->with('student:id,name,admission_number,deleted_at')->get()
            ->filter(fn (HostelResidency $stay): bool => $stay->student !== null && ! $stay->student->trashed());
        $out = HostelGatePass::query()->whereIn('open_student_id', $residents->pluck('student_id'))
            ->pluck('open_student_id')->flip();

        return Inertia::render('hostel/gate-passes', [
            'hostel' => ['id' => $hostel->id, 'name' => $hostel->name],
            'today' => $this->today()->toDateString(),
            'onlyOpen' => $onlyOpen,
            'residents' => $residents
                ->map(fn (HostelResidency $stay): array => [
                    'id' => $stay->student_id, 'name' => $stay->student->name,
                    'number' => $stay->student->admission_number,
                    'out' => $out->has($stay->student_id),
                ])->values(),
            'passes' => HostelGatePass::query()->where('hostel_id', $hostel->id)->with('student:id,name,deleted_at')
                ->when($onlyOpen, fn (Builder $query) => $query->whereNull('returned_at'))
                ->orderByDesc('issued_at')->orderByDesc('id')->paginate(20)->withQueryString()
                ->through(fn (HostelGatePass $pass): array => [
                    'id' => $pass->id, 'student' => $pass->student?->name,
                    'issuedAt' => $pass->issued_at->toIso8601String(),
                    'expectedOn' => $pass->expected_on->toDateString(),
                    'reason' => $pass->reason, 'returnedAt' => $pass->returned_at?->toIso8601String(),
                    'issuedBy' => $pass->issued_by_name, 'returnedBy' => $pass->returned_by_name,
                ]),
        ]);
    }

    public function store(Request $request, Hostel $hostel): RedirectResponse
    {
        $user = $this->user($request);
        $this->access->authorizeOpen($user, $hostel);
        $data = $request->validate([
            'student_id' => ['required', 'integer'],
            'expected_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$this->today()->toDateString()],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($hostel, $user, $data): void {
            $stay = HostelResidency::query()->current()->where('hostel_id', $hostel->id)
                ->where('student_id', $data['student_id'])->lockForUpdate()->first();
            if ($stay === null || ! $stay->student()->whereNull('students.deleted_at')->exists()) {
                throw ValidationException::withMessages(['student_id' => __('This student does not currently live here.')]);
            }
            if (HostelGatePass::query()->where('open_student_id', $data['student_id'])->exists()) {
                throw ValidationException::withMessages(['student_id' => __('This student already has an open gate pass.')]);
            }

            HostelGatePass::create([
                ...$data, 'hostel_id' => $hostel->id, 'issued_at' => now(),
                'issued_by_name' => $user->name, 'open_student_id' => $data['student_id'],
            ]);
        });

        return back()->with('success', __('Gate pass issued.'));
    }

    public function returned(Request $request, Hostel $hostel, int $pass): RedirectResponse
    {
        $user = $this->user($request);
        $this->access->authorizeOpen($user, $hostel);
        DB::transaction(function () use ($hostel, $pass, $user): void {
            $record = HostelGatePass::query()->where('hostel_id', $hostel->id)->lockForUpdate()->findOrFail($pass);
            if ($record->returned_at === null) {
                $record->update(['returned_at' => now(), 'returned_by_name' => $user->name, 'open_student_id' => null]);
            }
        });

        return back()->with('success', __('Return recorded.'));
    }
}

<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\SettingsRequest;
use App\Models\TeachingHoliday;
use App\Services\Attendance\AttendanceSettings;
use App\Support\StudentAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Sessions, hours, deadlines and permissions. Holidays are those of the syllabus calendar, not a second list. */
class SettingsController extends Controller
{
    use AttendancePages;

    public function __construct(private readonly AttendanceSettings $settings, private readonly StudentAccess $access) {}

    public function edit(Request $request): Response
    {
        $user = $this->user($request);
        $branchId = $this->access->branchLimit($user);
        $settings = $this->settings->all();

        return Inertia::render('attendance/settings', [
            'settings' => $settings,
            'names' => $this->settings->names(),
            'timezone' => $this->tenant()->timezone ?: 'Asia/Karachi',
            'holidays' => TeachingHoliday::query()->with('branch:id,name')
                ->when($branchId !== null, fn (Builder $query) => $query->where(fn (Builder $own) => $own->whereNull('branch_id')->orWhere('branch_id', $branchId)))
                ->orderByDesc('starts_on')->limit(100)->get()->map(fn (TeachingHoliday $holiday): array => [
                    'id' => $holiday->id, 'name' => $holiday->name, 'starts_on' => $holiday->starts_on->toDateString(), 'ends_on' => $holiday->ends_on->toDateString(),
                    'branch' => $holiday->branch?->name, 'can_delete' => Gate::allows('delete', $holiday),
                ]),
            'choices' => $this->choices($user),
            'canManage' => $user->isMadrasaAdmin(),
            'canAddHoliday' => Gate::allows('create', TeachingHoliday::class),
            'base' => $this->base($request),
        ]);
    }

    public function update(SettingsRequest $request): RedirectResponse
    {
        $this->settings->save($this->tenant(), $request->settings());

        return back()->with('success', __('Settings saved.'));
    }
}

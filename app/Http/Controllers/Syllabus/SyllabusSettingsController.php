<?php

namespace App\Http\Controllers\Syllabus;

use App\Http\Controllers\Controller;
use App\Http\Requests\Syllabus\SettingsRequest;
use App\Jobs\DeliverSyllabusAlert;
use App\Models\SyllabusAlert;
use App\Models\SyllabusProgram;
use App\Models\TeachingHoliday;
use App\Services\Academics\AcademicOptions;
use App\Services\Syllabus\SyllabusCatalog;
use App\Services\Syllabus\SyllabusHistory;
use App\Services\Syllabus\SyllabusSettings;
use App\Services\Syllabus\TeachingCalendar;
use App\Support\StudentAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Working days, holidays, the madrasa's own programs and the alerts. */
class SyllabusSettingsController extends Controller
{
    use MiqdarPages;

    public function __construct(private readonly SyllabusSettings $settings, private readonly SyllabusHistory $history, private readonly StudentAccess $access) {}

    public function edit(Request $request, AcademicOptions $options): Response
    {
        Gate::authorize('viewAny', TeachingHoliday::class);
        $user = $this->user($request);
        $isAdmin = $user->isMadrasaAdmin();
        $branchId = $this->access->branchLimit($user);

        return Inertia::render('miqdar/settings', [
            'settings' => $this->settings->all(),
            'holidays' => TeachingHoliday::query()->with('branch:id,name')
                ->when($branchId !== null, fn (Builder $query) => $query->where(fn (Builder $own) => $own->whereNull('branch_id')->orWhere('branch_id', $branchId)))
                ->orderByDesc('starts_on')->limit(100)->get()->map(fn (TeachingHoliday $holiday): array => [
                    'id' => $holiday->id, 'name' => $holiday->name, 'starts_on' => $holiday->starts_on->toDateString(), 'ends_on' => $holiday->ends_on->toDateString(),
                    'branch' => $holiday->branch?->name, 'can_delete' => Gate::allows('delete', $holiday),
                ]),
            'programs' => SyllabusProgram::query()->orderBy('name')->get(['id', 'name', 'behaves_like', 'measure', 'unit_label', 'is_active']),
            'builtIn' => array_keys(SyllabusCatalog::PROGRAMS),
            'measures' => SyllabusCatalog::MEASURES,
            'alertTypes' => SyllabusSettings::ALERTS,
            'channels' => array_map(fn (string $channel): array => ['key' => $channel, 'ready' => DeliverSyllabusAlert::ready($channel)], SyllabusSettings::CHANNELS),
            'alerts' => $isAdmin ? SyllabusAlert::query()->with('user:id,name')->latest('id')->limit(20)->get()->map(fn (SyllabusAlert $alert): array => [
                'id' => $alert->id, 'type' => $alert->type, 'title' => $alert->title, 'message' => $alert->message, 'to' => $alert->user?->name, 'at' => $alert->created_at?->toIso8601String(),
                'is_read' => $alert->read_at !== null, 'channel' => $alert->channel, 'delivery_status' => $alert->delivery_status, 'delivery_detail' => $alert->delivery_detail,
            ]) : [],
            'branches' => $options->branches($user),
            'canManage' => $isAdmin,
            'base' => $this->base($request),
        ]);
    }

    public function update(SettingsRequest $request): RedirectResponse
    {
        $this->settings->save($this->tenant(), $request->settings());

        return back()->with('success', __('Settings saved.'));
    }

    public function storeHoliday(Request $request): RedirectResponse
    {
        Gate::authorize('create', TeachingHoliday::class);
        $user = $this->user($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('tenant_id', $this->tenant()->id)],
        ]);
        $this->refuseIf(TeachingCalendar::day($data['starts_on'])->diffInDays(TeachingCalendar::day($data['ends_on'])) > 120, __('A holiday can last 120 days at most.'));
        // A branch admin closes only the own branch.
        $data['branch_id'] = $user->isMadrasaAdmin() ? ($data['branch_id'] ?? null) : $this->access->authorizedBranchId($user);

        DB::transaction(function () use ($data, $user): void {
            $holiday = TeachingHoliday::create([...$data, 'created_by' => $user->id]);
            $this->history->record('created', $holiday, $holiday->name, $user, new: ['starts_on' => $holiday->starts_on->toDateString(), 'ends_on' => $holiday->ends_on->toDateString()]);
        });

        return back()->with('success', __('The holiday is saved. Plans and dates leave these days out.'));
    }

    public function destroyHoliday(Request $request, TeachingHoliday $holiday): RedirectResponse
    {
        Gate::authorize('delete', $holiday);
        DB::transaction(function () use ($holiday, $request): void {
            $this->history->record('deleted', $holiday, $holiday->name, $this->user($request), ['starts_on' => $holiday->starts_on->toDateString(), 'ends_on' => $holiday->ends_on->toDateString()]);
            $holiday->delete();
        });

        return back()->with('success', __('The holiday is removed.'));
    }

    public function storeProgram(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($user->isMadrasaAdmin(), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('syllabus_programs', 'name')->where('tenant_id', $this->tenant()->id)],
            'behaves_like' => ['required', Rule::in(array_keys(SyllabusCatalog::PROGRAMS))],
            'measure' => ['required', Rule::in(SyllabusCatalog::MEASURES)],
            'unit_label' => ['nullable', 'required_if:measure,custom', 'string', 'max:40'],
        ]);
        DB::transaction(function () use ($data, $user): void {
            $program = SyllabusProgram::create([...$data, 'unit_label' => $data['measure'] === 'custom' ? $data['unit_label'] : null, 'is_active' => true, 'created_by' => $user->id]);
            $this->history->record('created', $program, $program->name, $user);
        });

        return back()->with('success', __('The program is added.'));
    }

    /** Out of use hides it from new syllabi; those that have it keep it. */
    public function toggleProgram(Request $request, SyllabusProgram $program): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($user->isMadrasaAdmin(), 403);
        DB::transaction(function () use ($program, $user): void {
            $program->update(['is_active' => ! $program->is_active]);
            $this->history->record($program->is_active ? 'restored' : 'archived', $program, $program->name, $user);
        });

        return back()->with('success', $program->is_active ? __('The program is in use again.') : __('The program is out of use.'));
    }
}

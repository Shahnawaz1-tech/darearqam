<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Http\Controllers\Controller;
use App\Models\AcademicActivity;
use App\Models\AcademicSession;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentPlacement;
use App\Services\Academics\AcademicOptions;
use App\Services\Academics\AcademicPresenter;
use App\Services\Academics\PromotionPlanner;
use App\Support\ClassAccess;
use App\Support\StudentAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Choose, review, confirm. The plan waits in the user's session between the
 * review and the confirmation, so the browser cannot change it in between.
 *
 * @phpstan-import-type Plan from PromotionPlanner
 */
class PromotionController extends Controller
{
    use ActsInMadrasa;

    private const PLANS = 'promotion_plans';

    public function __construct(
        private readonly PromotionPlanner $planner,
        private readonly AcademicOptions $options,
        private readonly StudentAccess $access,
        private readonly ClassAccess $classes,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Student::class);
        $user = $this->user($request);
        $sessionId = $this->number($request, 'from_session_id') ?: (string) $this->options->defaultSession()?->id;
        $classId = $this->number($request, 'from_class_id');
        $sectionId = $this->number($request, 'from_section_id');
        $session = $sessionId === '' ? null : $this->options->session((int) $sessionId);
        abort_if($classId !== '' && ! $this->classes->allows($user, (int) $classId), 404);

        return Inertia::render('admin/promotions', [
            'filters' => ['from_session_id' => $sessionId, 'from_class_id' => $classId, 'from_section_id' => $sectionId],
            'students' => $session === null || $classId === '' ? null
                : $this->planner->candidates($user, $session, (int) $classId, $sectionId === '' ? null : (int) $sectionId),
            'classes' => $this->options->classes($user, archived: true),
            'academicSessions' => $this->options->sessions(),
            'batches' => $this->batches($request),
            'today' => $this->today()->toDateString(),
            'canOverride' => $user->isMadrasaAdmin(),
        ]);
    }

    public function plan(Request $request): RedirectResponse
    {
        Gate::authorize('viewAny', Student::class);
        $user = $this->user($request);
        $tenantId = $this->tenant()->id;
        $class = fn () => Rule::exists('classes', 'id')->where('tenant_id', $tenantId)->where('is_active', true);
        $section = fn (string $outcome) => Rule::exists('student_sections', 'id')->where('tenant_id', $tenantId)
            ->where('class_id', $request->input("{$outcome}.class_id"))->where('is_active', true);
        $data = $request->validate([
            'from_session_id' => ['required', 'integer', Rule::exists('academic_sessions', 'id')->where('tenant_id', $tenantId)],
            'from_class_id' => ['required', 'integer', Rule::exists('classes', 'id')->where('tenant_id', $tenantId)],
            'to_session_id' => ['nullable', 'integer', Rule::exists('academic_sessions', 'id')->where('tenant_id', $tenantId)->where('is_active', true)],
            'outcomes' => ['required', 'array', 'min:1', 'max:500'],
            'outcomes.*' => ['required', Rule::in(PromotionPlanner::OUTCOMES)],
            'promote.class_id' => ['nullable', 'integer', $class()],
            'promote.section_id' => ['nullable', 'integer', $section('promote')],
            'repeat.class_id' => ['nullable', 'integer', $class()],
            'repeat.section_id' => ['nullable', 'integer', $section('repeat')],
            'effective_on' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:255'],
            'capacity_override' => ['boolean'],
        ], ['outcomes.required' => __('Decide about at least one student.')]);
        if (($data['capacity_override'] ?? false) && ! $user->isMadrasaAdmin()) {
            throw ValidationException::withMessages(['capacity_override' => __('Only a madrasa administrator can override class or section capacity.')]);
        }
        Gate::authorize('view', MadrasaClass::query()->findOrFail((int) $data['from_class_id']));

        $id = fn (string $key): ?int => data_get($data, $key) === null ? null : (int) data_get($data, $key);
        $outcomes = [];
        foreach ($data['outcomes'] as $studentId => $outcome) {
            $outcomes[(int) $studentId] = (string) $outcome;
        }
        /** @var Plan $plan */
        $plan = [
            'tenant_id' => (int) $tenantId,
            'from_session_id' => (int) $data['from_session_id'],
            'from_class_id' => (int) $data['from_class_id'],
            'to_session_id' => $id('to_session_id'),
            'outcomes' => $outcomes,
            'promote' => ['class_id' => $id('promote.class_id'), 'section_id' => $id('promote.section_id')],
            'repeat' => ['class_id' => $id('repeat.class_id'), 'section_id' => $id('repeat.section_id')],
            'date' => (string) $data['effective_on'],
            'reason' => $data['reason'] ?? null,
            'override' => (bool) ($data['capacity_override'] ?? false),
        ];
        $this->planner->review($user, $plan);

        $key = (string) Str::uuid();
        // A few open tabs are enough.
        $request->session()->put(self::PLANS, [...array_slice((array) $request->session()->get(self::PLANS, []), -4, null, true), $key => $plan]);

        return to_route('admin.promotions.review', $key);
    }

    public function review(Request $request, string $key): Response|RedirectResponse
    {
        Gate::authorize('viewAny', Student::class);
        $plan = $this->find($request, $key);
        if ($plan === null) {
            return $this->gone($key);
        }

        try {
            $review = $this->planner->review($this->user($request), $plan);
        } catch (ValidationException $exception) {
            return to_route('admin.promotions.index', ['from_session_id' => $plan['from_session_id'], 'from_class_id' => $plan['from_class_id']])
                ->withErrors($exception->errors());
        }

        return Inertia::render('admin/promotion-review', [
            'planKey' => $key,
            'review' => $review,
            'plan' => [
                'from_session_id' => $plan['from_session_id'],
                'from_class_id' => $plan['from_class_id'],
                'from_session' => AcademicSession::query()->whereKey($plan['from_session_id'])->value('name'),
                'from_class' => MadrasaClass::query()->whereKey($plan['from_class_id'])->value('name'),
                'to_session' => $plan['to_session_id'] === null ? null : AcademicSession::query()->whereKey($plan['to_session_id'])->value('name'),
                'date' => $plan['date'],
                'reason' => $plan['reason'],
                'override' => $plan['override'],
            ],
        ]);
    }

    public function confirm(Request $request, string $key): RedirectResponse
    {
        Gate::authorize('viewAny', Student::class);
        $request->validate(['confirmed' => ['accepted']]);
        $plan = $this->find($request, $key);
        if ($plan === null) {
            return $this->gone($key);
        }
        $this->planner->carryOut($this->user($request), $plan, $key);
        $request->session()->forget(self::PLANS.'.'.$key);

        return to_route('admin.promotions.show', $key)->with('success', __('The promotion is done.'));
    }

    public function show(Request $request, string $batch): Response
    {
        Gate::authorize('viewAny', Student::class);
        $rows = StudentPlacement::query()->where('batch_id', $batch)
            ->whereIn('student_id', $this->access->scopeStudents($this->user($request))->withTrashed()->select('students.id'))
            ->with(AcademicPresenter::PLACEMENT_WITH)->orderBy('kind')->orderBy('id')->get();
        abort_if($rows->isEmpty(), 404);

        return Inertia::render('admin/promotion', [
            'batch' => $batch,
            'rows' => $rows->map(AcademicPresenter::placement(...)),
        ]);
    }

    /** @return list<array<string, mixed>> The latest promotions the user may see. */
    private function batches(Request $request): array
    {
        $user = $this->user($request);
        $branchId = $this->access->branchLimit($user);

        return array_values(AcademicActivity::query()->where('action', 'promotion')
            ->when($branchId !== null, fn (Builder $query) => $query->where('branch_id', $branchId))
            ->with('user:id,name')->latest('id')->limit(10)->get()
            ->map(fn (AcademicActivity $activity): array => [
                'batch' => $activity->details['batch'] ?? null,
                'title' => $activity->title,
                'to' => $activity->details['to'] ?? null,
                'totals' => array_intersect_key($activity->details ?? [], array_flip(PromotionPlanner::OUTCOMES)),
                'by' => $activity->user?->name,
                'at' => $activity->created_at?->toIso8601String(),
            ])->filter(fn (array $row): bool => $row['batch'] !== null)->all());
    }

    /** @return Plan|null */
    private function find(Request $request, string $key): ?array
    {
        /** @var array<string, Plan> $plans */
        $plans = $request->session()->get(self::PLANS, []);
        $plan = $plans[$key] ?? null;

        // A plan made in one madrasa means nothing in another.
        return $plan !== null && $plan['tenant_id'] === (int) $this->tenant()->id ? $plan : null;
    }

    private function gone(string $key): RedirectResponse
    {
        return StudentPlacement::query()->where('batch_id', $key)->exists()
            ? to_route('admin.promotions.show', $key)
            : to_route('admin.promotions.index')->withErrors(['outcomes' => __('This plan is not there any more. Choose the students again.')]);
    }
}

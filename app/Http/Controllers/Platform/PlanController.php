<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\PlatformAuditLog;
use App\Models\User;
use App\Services\SubscriptionSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Plans, and the trial and grace rules that apply to every madrasa. */
class PlanController extends Controller
{
    public function index(SubscriptionSettings $settings): Response
    {
        return Inertia::render('platform/plans', [
            'plans' => Plan::query()->withCount('tenants')->orderByDesc('is_active')->orderBy('name')->get()
                ->map(fn (Plan $plan): array => [
                    ...$plan->only(['id', 'name', 'description', 'student_limit', 'monthly_price', 'is_active']),
                    'madrasas' => (int) $plan->getAttribute('tenants_count'),
                ]),
            'settings' => $settings->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        DB::transaction(function () use ($request): void {
            $plan = Plan::query()->create($this->validated($request));
            $this->log($request, 'plan_created', $plan->name);
        });

        return back()->with('success', __('The plan is saved.'));
    }

    public function update(Request $request, Plan $plan): RedirectResponse
    {
        DB::transaction(function () use ($request, $plan): void {
            $before = $plan->only(['name', 'student_limit', 'monthly_price', 'is_active']);
            $plan->update($this->validated($request, $plan));
            $changes = [];
            foreach ($plan->only(array_keys($before)) as $key => $value) {
                if ($before[$key] !== $value) {
                    $changes[$key] = [$before[$key], $value];
                }
            }
            $this->log($request, 'plan_changed', $plan->name, $changes);
        });

        return back()->with('success', __('The plan is saved.'));
    }

    public function destroy(Request $request, Plan $plan): RedirectResponse
    {
        DB::transaction(function () use ($request, $plan): void {
            $plan = Plan::query()->whereKey($plan->id)->lockForUpdate()->firstOrFail();
            if ($plan->tenants()->exists()) {
                throw ValidationException::withMessages(['plan' => __('Madrasas are using this plan. Make it inactive instead.')]);
            }
            $plan->delete();
            $this->log($request, 'plan_deleted', $plan->name);
        });

        return back()->with('success', __('The plan is deleted.'));
    }

    public function settings(Request $request, SubscriptionSettings $settings): RedirectResponse
    {
        $data = $request->validate([
            'trial_days' => ['required', 'integer', 'min:1', 'max:365'],
            'grace_days' => ['required', 'integer', 'min:0', 'max:90'],
            'trial_student_limit' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ]);
        /** @var User $actor */
        $actor = $request->user();
        $before = $settings->get();
        $after = [
            'trial_days' => (int) $data['trial_days'],
            'grace_days' => (int) $data['grace_days'],
            'trial_student_limit' => isset($data['trial_student_limit']) ? (int) $data['trial_student_limit'] : null,
        ];

        DB::transaction(function () use ($request, $settings, $actor, $before, $after): void {
            $settings->save($after, $actor);
            $changes = [];
            foreach ($after as $key => $value) {
                if ($before[$key] !== $value) {
                    $changes[$key] = [$before[$key], $value];
                }
            }
            $this->log($request, 'trial_rules_changed', null, $changes);
        });

        return back()->with('success', __('The trial rules are saved.'));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Plan $plan = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('plans', 'name')->ignore($plan?->id)],
            'description' => ['nullable', 'string', 'max:500'],
            'student_limit' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'monthly_price' => ['nullable', 'numeric', 'min:0', 'max:9999999', 'decimal:0,2'],
            'is_active' => ['required', 'boolean'],
        ]);
    }

    /** @param array<string, mixed> $changes */
    private function log(Request $request, string $action, ?string $note, array $changes = []): void
    {
        PlatformAuditLog::query()->create([
            'actor_id' => $request->user()?->getAuthIdentifier(),
            'action' => $action,
            'note' => $note,
            'changes' => $changes ?: null,
        ]);
    }
}

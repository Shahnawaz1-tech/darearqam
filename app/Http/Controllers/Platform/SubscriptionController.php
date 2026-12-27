<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Services\MadrasaLifecycle;
use App\Services\MadrasaSubscriptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The plan of one madrasa: choose, renew, cancel. MadrasaSubscriptions keeps the history. */
class SubscriptionController extends Controller
{
    public function __construct(private readonly MadrasaSubscriptions $subscriptions) {}

    public function update(Request $request, Tenant $tenant): RedirectResponse
    {
        $data = $request->validate([
            'plan_id' => ['nullable', 'integer', Rule::exists(Plan::class, 'id')->where(
                fn ($query) => $query->where(fn ($either) => $either->where('is_active', true)->orWhere('id', $tenant->plan_id)),
            )],
            'billing' => ['nullable', Rule::in(Subscription::BILLING)],
            'price' => PlanController::PRICE_RULES,
            'access_ends_on' => ['nullable', ...MadrasaLifecycle::END_DATE_RULES],
            'student_limit_override' => PlanController::LIMIT_RULES,
            'staff_limit_override' => PlanController::LIMIT_RULES,
            'branch_limit_override' => PlanController::LIMIT_RULES,
            'storage_limit_override' => PlanController::LIMIT_RULES,
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $this->subscriptions->change($tenant, $this->actor($request), [
            'plan_id' => PlanController::number($data, 'plan_id'),
            'student_limit_override' => PlanController::number($data, 'student_limit_override'),
            'staff_limit_override' => PlanController::number($data, 'staff_limit_override'),
            'branch_limit_override' => PlanController::number($data, 'branch_limit_override'),
            'storage_limit_override' => PlanController::number($data, 'storage_limit_override'),
            'billing' => $data['billing'] ?? null,
            'price' => $this->price($data),
            'access_ends_on' => $data['access_ends_on'] ?? null,
            'note' => $data['note'] ?? null,
        ]);

        return back()->with('success', __('The plan is saved.'));
    }

    public function renew(Request $request, Tenant $tenant): RedirectResponse
    {
        $data = $request->validate([
            'ends_on' => ['required', ...MadrasaLifecycle::END_DATE_RULES],
            'billing' => ['required', Rule::in(Subscription::BILLING)],
            'price' => PlanController::PRICE_RULES,
            'note' => ['nullable', 'string', 'max:500'],
            'request_key' => ['required', 'uuid'],
        ]);

        $this->subscriptions->renew($tenant, $this->actor($request), [
            'ends_on' => (string) $data['ends_on'],
            'billing' => (string) $data['billing'],
            'price' => $this->price($data),
            'note' => $data['note'] ?? null,
            'request_key' => (string) $data['request_key'],
        ]);

        return back()->with('success', __('The plan is renewed.'));
    }

    public function cancel(Request $request, Tenant $tenant): RedirectResponse
    {
        $data = $request->validate([
            'ends_on' => ['required', ...MadrasaLifecycle::END_DATE_RULES],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);
        $this->subscriptions->cancel($tenant, $this->actor($request), (string) $data['ends_on'], $data['reason']);

        return back()->with('success', __('The plan is cancelled. Everything works until its last day.'));
    }

    public function resume(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->subscriptions->resume($tenant, $this->actor($request));

        return back()->with('success', __('The plan is no longer cancelled.'));
    }

    /**
     * Written the way the database gives it back, so the same price is not seen
     * as a change. Null means the usual price of the plan.
     *
     * @param  array<string, mixed>  $data
     */
    private function price(array $data): ?string
    {
        return isset($data['price']) ? number_format((float) $data['price'], 2, '.', '') : null;
    }

    private function actor(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}

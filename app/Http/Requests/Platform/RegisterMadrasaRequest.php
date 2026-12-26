<?php

namespace App\Http\Requests\Platform;

use App\Http\Controllers\Platform\OverviewController;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\MadrasaLifecycle;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Validation\Rule;

/** A new madrasa: its details, its administrator, its plan, and whether it opens now. */
class RegisterMadrasaRequest extends MadrasaRequest
{
    public const PLAN_TRIAL = 'trial';

    public const PLAN_NONE = 'none';

    public function rules(): array
    {
        $today = CarbonImmutable::now(OverviewController::TIMEZONE)->toDateString();

        return [
            ...parent::rules(),
            ...AdministratorRequest::fields(),
            // "trial", "none", or the number of a plan that is offered.
            'plan' => ['required', 'string', 'max:20', function (string $attribute, mixed $value, Closure $fail): void {
                if (! in_array($value, [self::PLAN_TRIAL, self::PLAN_NONE], true)
                    && (! ctype_digit((string) $value) || ! Plan::query()->whereKey((int) $value)->where('is_active', true)->exists())) {
                    $fail(__('Choose a plan from the list.'));
                }
            }],
            'billing' => ['nullable', Rule::in(Subscription::BILLING)],
            'access_ends_on' => ['nullable', 'required_if:plan,'.self::PLAN_TRIAL, ...MadrasaLifecycle::END_DATE_RULES, 'after_or_equal:'.$today],
            'open' => ['required', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            ...parent::messages(),
            'access_ends_on.required_if' => __('A free trial needs a last day.'),
            'access_ends_on.after_or_equal' => __('The last day cannot be in the past.'),
        ];
    }

    /** @return array{plan_id: int|null, is_trial: bool, access_ends_on: string|null} */
    public function plan(): array
    {
        $data = $this->validated();

        return [
            'plan_id' => ctype_digit((string) $data['plan']) ? (int) $data['plan'] : null,
            'is_trial' => $data['plan'] === self::PLAN_TRIAL,
            'access_ends_on' => $data['access_ends_on'] ?? null,
        ];
    }
}

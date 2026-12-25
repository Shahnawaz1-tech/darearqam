<?php

namespace App\Services;

use App\Models\Plan;
use App\Models\PlanPayment;
use App\Models\PlatformAuditLog;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\MadrasaStatusNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * A madrasa's life on the platform: application, approval, suspension, plan,
 * and what it paid.
 * Every step locks the madrasa and is written to the platform's own log.
 */
class MadrasaLifecycle
{
    /** An end date the owner types, wherever it is typed. */
    public const END_DATE_RULES = ['date_format:Y-m-d', 'after:2020-01-01', 'before:2100-01-01'];

    public function __construct(
        private readonly SubscriptionSettings $settings,
        private readonly AdmissionCatalogDefaults $catalogDefaults,
    ) {}

    /**
     * The applicant is remembered but gets no access: they become the owner only
     * when the platform approves.
     *
     * @param  array{name: string, city?: string|null, contact_phone?: string|null, contact_email?: string|null}  $data
     */
    public function apply(User $applicant, array $data): Tenant
    {
        $madrasa = DB::transaction(function () use ($applicant, $data): Tenant {
            User::query()->whereKey($applicant->id)->lockForUpdate()->first();

            if (Tenant::query()->where('applied_by_id', $applicant->id)->where('status', Tenant::STATUS_PENDING)->exists()) {
                throw ValidationException::withMessages(['name' => __('You already have an application waiting for approval.')]);
            }

            $madrasa = new Tenant([
                'name' => $data['name'],
                'contact_phone' => $data['contact_phone'] ?? null,
                'contact_email' => $data['contact_email'] ?? null,
            ]);
            $madrasa->forceFill([
                'city' => $data['city'] ?? null,
                'status' => Tenant::STATUS_PENDING,
                'applied_by_id' => $applicant->id,
            ])->save();
            $this->log($madrasa, $applicant, 'applied');

            return $madrasa;
        });

        $this->notify(User::query()->where('is_platform_admin', true)->get()->all(), $madrasa, 'applied');

        return $madrasa;
    }

    /** Opens the madrasa, makes the applicant its owner and starts the trial. */
    public function approve(Tenant $madrasa, User $actor): void
    {
        $madrasa = DB::transaction(function () use ($madrasa, $actor): Tenant {
            $madrasa = $this->lock($madrasa, [Tenant::STATUS_PENDING, Tenant::STATUS_REJECTED]);
            $owner = $madrasa->applicant;

            if ($owner === null) {
                throw ValidationException::withMessages(['action' => __('The person who applied no longer has an account.')]);
            }

            $endsOn = $this->today($madrasa)->addDays($this->settings->get()['trial_days']);
            $madrasa->forceFill([
                'status' => Tenant::STATUS_ACTIVE,
                'status_reason' => null,
                'approved_at' => now(),
                'is_trial' => true,
                'access_ends_on' => $endsOn->toDateString(),
            ])->save();
            $madrasa->users()->syncWithoutDetaching([$owner->id => ['role' => Tenant::ROLE_OWNER]]);
            $this->settleRegistration($owner, $madrasa, $actor, 'approved', null);
            $this->catalogDefaults->seed($madrasa);
            $this->log($madrasa, $actor, 'approved', null, ['access_ends_on' => [null, $endsOn->toDateString()]]);

            return $madrasa;
        });

        $this->notify([$madrasa->applicant], $madrasa, 'approved');
    }

    public function reject(Tenant $madrasa, User $actor, string $reason): void
    {
        $madrasa = DB::transaction(function () use ($madrasa, $actor, $reason): Tenant {
            $madrasa = $this->lock($madrasa, [Tenant::STATUS_PENDING]);
            $madrasa->forceFill(['status' => Tenant::STATUS_REJECTED, 'status_reason' => $reason])->save();
            if ($madrasa->applicant !== null) {
                $this->settleRegistration($madrasa->applicant, $madrasa, $actor, 'rejected', $reason);
            }
            $this->log($madrasa, $actor, 'rejected', $reason);

            return $madrasa;
        });

        $this->notify([$madrasa->applicant], $madrasa, 'rejected', $reason);
    }

    public function suspend(Tenant $madrasa, User $actor, string $reason): void
    {
        $madrasa = $this->changeStatus($madrasa, $actor, Tenant::STATUS_ACTIVE, Tenant::STATUS_SUSPENDED, 'suspended', $reason);
        $this->notify($this->owners($madrasa), $madrasa, 'suspended', $reason);
    }

    public function reactivate(Tenant $madrasa, User $actor): void
    {
        $madrasa = $this->changeStatus($madrasa, $actor, Tenant::STATUS_SUSPENDED, Tenant::STATUS_ACTIVE, 'reactivated', null);
        $this->notify($this->owners($madrasa), $madrasa, 'reactivated');
    }

    /**
     * @param  array{plan_id: int|null, access_ends_on: string|null, student_limit_override: int|null, note?: string|null}  $data
     */
    public function setSubscription(Tenant $madrasa, User $actor, array $data): void
    {
        DB::transaction(function () use ($madrasa, $actor, $data): void {
            $madrasa = $this->lock($madrasa, [Tenant::STATUS_ACTIVE, Tenant::STATUS_SUSPENDED]);
            $before = $this->subscription($madrasa);
            $madrasa->forceFill([
                'plan_id' => $data['plan_id'],
                // A plan ends the trial. Without a plan it stays what it was.
                'is_trial' => $data['plan_id'] === null && $madrasa->is_trial,
                'access_ends_on' => $data['access_ends_on'],
                'student_limit_override' => $data['student_limit_override'],
            ])->save();
            $after = $this->subscription($madrasa->unsetRelation('plan'));

            $changes = [];
            foreach ($after as $key => $value) {
                if ($before[$key] !== $value) {
                    $changes[$key] = [$before[$key], $value];
                }
            }
            if ($changes !== [] || filled($data['note'] ?? null)) {
                $this->log($madrasa, $actor, 'subscription_changed', $data['note'] ?? null, $changes);
            }
        });
    }

    /**
     * Writes down a payment. The end date moves only when the owner gives a new
     * one with it. The same form sent twice is saved once.
     *
     * @param  array{amount: int, paid_on: string, method: string, reference: string|null, note: string|null, request_key: string, access_ends_on: string|null}  $data
     */
    public function recordPayment(Tenant $madrasa, User $actor, array $data): PlanPayment
    {
        return DB::transaction(function () use ($madrasa, $actor, $data): PlanPayment {
            $madrasa = $this->lock($madrasa, [Tenant::STATUS_ACTIVE, Tenant::STATUS_SUSPENDED]);
            ['access_ends_on' => $endsOn] = $data;
            unset($data['access_ends_on']);

            $same = PlanPayment::query()->where('tenant_id', $madrasa->id)->where('request_key', $data['request_key'])->first();
            if ($same !== null) {
                return $same;
            }

            $payment = PlanPayment::query()->create([
                ...$data, 'tenant_id' => $madrasa->id, 'recorded_by' => $actor->id, 'recorded_by_name' => $actor->name,
            ]);

            $changes = [];
            $before = $madrasa->access_ends_on?->toDateString();
            if ($endsOn !== null && $endsOn !== $before) {
                $madrasa->forceFill(['access_ends_on' => $endsOn])->save();
                $changes['access_ends_on'] = [$before, $endsOn];
            }
            $this->log($madrasa, $actor, 'payment_recorded', $this->describe($payment), $changes);

            return $payment;
        });
    }

    /** A wrong payment stays in the list and stops counting. The end date is left alone. */
    public function cancelPayment(PlanPayment $payment, User $actor, string $reason): void
    {
        DB::transaction(function () use ($payment, $actor, $reason): void {
            $payment = PlanPayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($payment->cancelled_at !== null) {
                return;
            }
            $payment->forceFill(['cancelled_at' => now(), 'cancelled_by_name' => $actor->name, 'cancel_reason' => $reason])->save();
            $this->log($payment->madrasa()->firstOrFail(), $actor, 'payment_cancelled', "{$this->describe($payment)} · {$reason}");
        });
    }

    private function describe(PlanPayment $payment): string
    {
        return $payment->number().' · Rs '.number_format($payment->amount);
    }

    /** @return array{plan: string|null, trial: bool, access_ends_on: string|null, student_limit_override: int|null} */
    private function subscription(Tenant $madrasa): array
    {
        return [
            'plan' => $madrasa->plan_id === null ? null : Plan::query()->find($madrasa->plan_id)?->name,
            'trial' => (bool) $madrasa->is_trial,
            'access_ends_on' => $madrasa->access_ends_on?->toDateString(),
            'student_limit_override' => $madrasa->student_limit_override,
        ];
    }

    private function changeStatus(Tenant $madrasa, User $actor, string $from, string $to, string $action, ?string $reason): Tenant
    {
        return DB::transaction(function () use ($madrasa, $actor, $from, $to, $action, $reason): Tenant {
            $madrasa = $this->lock($madrasa, [$from]);
            $madrasa->forceFill(['status' => $to, 'status_reason' => $reason])->save();
            $this->log($madrasa, $actor, $action, $reason);

            return $madrasa;
        });
    }

    /** @param list<string> $allowed */
    private function lock(Tenant $madrasa, array $allowed): Tenant
    {
        $fresh = Tenant::query()->whereKey($madrasa->id)->lockForUpdate()->firstOrFail();

        if (! in_array($fresh->status, $allowed, true)) {
            throw ValidationException::withMessages(['action' => __('The status of this madrasa has already changed. Refresh the page and try again.')]);
        }

        return $fresh;
    }

    /** An account made with the application opens or closes together with it. */
    private function settleRegistration(User $user, Tenant $madrasa, User $actor, string $status, ?string $reason): void
    {
        if ((int) $user->registration_tenant_id !== (int) $madrasa->id || $user->registration_status === $status) {
            return;
        }

        $previous = $user->registration_status;
        $approved = $status === 'approved';
        $user->forceFill([
            'registration_status' => $status,
            'approved_by' => $approved ? $actor->id : null,
            'approved_at' => $approved ? now() : null,
            'rejected_by' => $approved ? null : $actor->id,
            'rejected_at' => $approved ? null : now(),
            'rejection_reason' => $reason,
        ])->save();
        DB::table('user_approval_logs')->insert([
            'user_id' => $user->id, 'performed_by' => $actor->id, 'tenant_id' => $madrasa->id,
            'action' => $approved ? 'approve' : 'reject', 'previous_status' => $previous, 'new_status' => $status,
            'reason' => $reason, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @param array<string, mixed> $changes */
    private function log(Tenant $madrasa, User $actor, string $action, ?string $note = null, array $changes = []): void
    {
        PlatformAuditLog::query()->create([
            'tenant_id' => $madrasa->id,
            'actor_id' => $actor->id,
            'action' => $action,
            'note' => $note,
            'changes' => $changes ?: null,
        ]);
    }

    /** @return list<User> */
    private function owners(Tenant $madrasa): array
    {
        return array_values($madrasa->users()->wherePivot('role', Tenant::ROLE_OWNER)->get()->all());
    }

    /** @param array<int, User|null> $people */
    private function notify(array $people, Tenant $madrasa, string $action, ?string $reason = null): void
    {
        try {
            Notification::send(array_filter($people), new MadrasaStatusNotification($action, $madrasa->name, $reason));
        } catch (Throwable $exception) {
            // The change is saved; a mail problem must not undo or hide it.
            report($exception);
        }
    }

    private function today(Tenant $madrasa): CarbonImmutable
    {
        return CarbonImmutable::now($madrasa->timezone ?: 'Asia/Karachi');
    }
}

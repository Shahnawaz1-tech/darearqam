<?php

namespace App\Services;

use App\Models\Plan;
use App\Models\PlatformAuditLog;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\MadrasaStatusNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The plan of a madrasa: its start, changes, renewal and end. The columns of the
 * madrasa decide what its people may do; the subscriptions keep every period.
 * Only this class writes either, and always both together.
 */
class MadrasaSubscriptions
{
    private const OPENED = [Tenant::STATUS_ACTIVE, Tenant::STATUS_SUSPENDED];

    private const LIMITS = ['student_limit_override', 'staff_limit_override', 'branch_limit_override', 'storage_limit_override'];

    /** The first period of a madrasa that opens, from the plan and last day it was just given. */
    public function begin(Tenant $madrasa, User $actor, ?string $billing = null): Subscription
    {
        $plan = $madrasa->plan()->first();
        $billing = $plan === null ? null : ($billing ?? Subscription::MONTHLY);

        return $this->open($madrasa, $actor, $plan, $billing, $billing === null ? null : $plan->price($billing), $madrasa->today());
    }

    /**
     * Sets the plan, its last day and the madrasa's own limits. Another plan or
     * another way of paying begins a new period today. A new last day only
     * corrects the period there is; renew() adds one.
     *
     * @param  array{plan_id: int|null, billing?: string|null, price?: string|null, access_ends_on: string|null, student_limit_override: int|null, staff_limit_override?: int|null, branch_limit_override?: int|null, storage_limit_override?: int|null, note?: string|null}  $data
     */
    public function change(Tenant $madrasa, User $actor, array $data): void
    {
        DB::transaction(function () use ($madrasa, $actor, $data): void {
            $madrasa = MadrasaLifecycle::lock($madrasa, self::OPENED);
            $last = $this->last($madrasa);
            $before = $this->describe($madrasa, $last);
            $plan = $data['plan_id'] === null ? null : Plan::query()->findOrFail($data['plan_id']);
            $billing = $plan === null ? null : ($data['billing'] ?? Subscription::MONTHLY);
            $price = $billing === null ? null : ($data['price'] ?? $plan->price($billing));

            $madrasa->forceFill([
                'plan_id' => $plan?->id,
                // A plan ends the trial. Without a plan it stays what it was.
                'is_trial' => $plan === null && $madrasa->is_trial,
                'access_ends_on' => $data['access_ends_on'],
                ...array_map(fn (string $limit): ?int => $data[$limit] ?? null, array_combine(self::LIMITS, self::LIMITS)),
            ])->save();

            if ($last->plan_id === $plan?->id && $last->is_trial === $madrasa->is_trial && $last->billing === $billing) {
                $last = $this->moveLastDay($madrasa);
                $last->forceFill(['price' => $price])->save();
                // Without a last day there is nothing left that could end.
                if ($last->state === Subscription::CANCELLED && $madrasa->access_ends_on === null) {
                    $this->keep($last);
                }
            } else {
                $this->closeAll($madrasa);
                $last = $this->open($madrasa, $actor, $plan, $billing, $price, $madrasa->today());
            }

            $this->log($madrasa, $actor, 'subscription_changed', $data['note'] ?? null, $before, $last);
        });
    }

    /**
     * Adds a period of the same plan after the last one. The same form sent
     * twice is one renewal.
     *
     * @param  array{ends_on: string, billing: string, price: string|null, note: string|null, request_key: string}  $data
     */
    public function renew(Tenant $madrasa, User $actor, array $data): Subscription
    {
        return DB::transaction(function () use ($madrasa, $actor, $data): Subscription {
            $madrasa = MadrasaLifecycle::lock($madrasa, self::OPENED);
            $same = Subscription::query()->where('tenant_id', $madrasa->id)->where('request_key', $data['request_key'])->first();
            if ($same !== null) {
                return $same;
            }

            $startsOn = $this->renewsFrom($madrasa);
            if ($startsOn === null) {
                throw ValidationException::withMessages(['action' => __('Only a plan with a last day can be renewed. Choose a plan or a last day first.')]);
            }
            if ($data['ends_on'] < $startsOn) {
                throw ValidationException::withMessages(['ends_on' => __('The new period begins on :date, so its last day cannot be before that.', ['date' => $startsOn])]);
            }

            $before = $this->describe($madrasa, $this->last($madrasa));
            $period = $this->extend($madrasa, $actor, $startsOn, $data['ends_on'], $data['billing'], $data['price'], $data['request_key']);
            $this->log($madrasa, $actor, 'subscription_renewed', $data['note'], $before, $period);

            return $period;
        });
    }

    /** The plan ends on its last day and is not renewed. Until then nothing changes for the madrasa. */
    public function cancel(Tenant $madrasa, User $actor, string $endsOn, string $reason): void
    {
        $madrasa = DB::transaction(function () use ($madrasa, $actor, $endsOn, $reason): Tenant {
            $madrasa = MadrasaLifecycle::lock($madrasa, self::OPENED);
            $last = $this->last($madrasa);
            if ($madrasa->plan_id === null || $last->state === Subscription::CANCELLED || ! $last->isOpen($madrasa->today())) {
                throw ValidationException::withMessages(['action' => __('There is no running plan to cancel. Refresh the page and try again.')]);
            }
            if ($endsOn < $madrasa->today()) {
                throw ValidationException::withMessages(['ends_on' => __('The last day cannot be in the past.')]);
            }
            if ($madrasa->access_ends_on !== null && $endsOn > $madrasa->access_ends_on->toDateString()) {
                throw ValidationException::withMessages(['ends_on' => __('The plan already ends earlier than this day.')]);
            }

            $before = $this->describe($madrasa, $last);
            $madrasa->forceFill(['access_ends_on' => $endsOn])->save();
            $last = $this->moveLastDay($madrasa);
            $last->forceFill([
                'state' => Subscription::CANCELLED, 'cancelled_at' => now(),
                'cancelled_by_name' => $actor->name, 'cancel_reason' => $reason,
            ])->save();
            $this->log($madrasa, $actor, 'subscription_cancelled', $reason, $before, $last);

            return $madrasa;
        });

        MadrasaStatusNotification::tell($madrasa->owners(), $madrasa, 'plan_cancelled', $reason);
    }

    /** Takes a cancellation back while the plan still runs. Its last day stays where it is. */
    public function resume(Tenant $madrasa, User $actor): void
    {
        $madrasa = DB::transaction(function () use ($madrasa, $actor): Tenant {
            $madrasa = MadrasaLifecycle::lock($madrasa, self::OPENED);
            $last = $this->last($madrasa);
            if ($last->state !== Subscription::CANCELLED || ! $last->isOpen($madrasa->today())) {
                throw ValidationException::withMessages(['action' => __('This plan is not cancelled, or it has already ended. Refresh the page and try again.')]);
            }
            $before = $this->describe($madrasa, $last);
            $this->keep($last);
            $this->log($madrasa, $actor, 'subscription_resumed', null, $before, $last);

            return $madrasa;
        });

        MadrasaStatusNotification::tell($madrasa->owners(), $madrasa, 'plan_resumed');
    }

    /**
     * A new last day that came with a payment. For a plan that is a renewal; a
     * trial, or an earlier day, only moves. The caller holds the lock and logs it.
     */
    public function paidUntil(Tenant $madrasa, ?User $actor, string $endsOn): void
    {
        $last = $this->last($madrasa);
        $startsOn = $this->renewsFrom($madrasa);

        if ($startsOn !== null && $endsOn >= $startsOn) {
            $this->extend($madrasa, $actor, $startsOn, $endsOn, $last->billing ?? Subscription::MONTHLY, $last->price);

            return;
        }

        $madrasa->forceFill(['access_ends_on' => $endsOn])->save();
        $this->moveLastDay($madrasa);
    }

    /**
     * The first day of a renewal: the day after the last one, or today when the
     * grace days are over too. Null when there is nothing to renew.
     */
    public function renewsFrom(Tenant $madrasa): ?string
    {
        if ($madrasa->plan_id === null || $madrasa->access_ends_on === null) {
            return null;
        }

        return $madrasa->today() <= $madrasa->graceEndsOn()?->toDateString()
            ? $madrasa->access_ends_on->toImmutable()->addDay()->toDateString()
            : $madrasa->today();
    }

    /**
     * What the platform owner sees and may do. It reads only.
     *
     * @return array<string, mixed>
     */
    public function overview(Tenant $madrasa): array
    {
        $today = $madrasa->today();
        $periods = Subscription::query()->where('tenant_id', $madrasa->id)->latest('starts_on')->latest('id')->limit(50)->get();
        $live = $periods->filter(fn (Subscription $period): bool => in_array($period->state, Subscription::LIVE, true));
        $last = $live->first();
        $now = $live->first(fn (Subscription $period): bool => $period->starts_on->toDateString() <= $today) ?? $last;
        $opened = in_array($madrasa->status, self::OPENED, true);
        $running = $opened && $madrasa->plan_id !== null
            && ($madrasa->access_ends_on === null || $madrasa->access_ends_on->toDateString() >= $today);
        $cancelled = $last?->state === Subscription::CANCELLED;

        return [
            // Of the last period: it is what a renewal goes on with.
            'billing' => $last?->billing,
            'price' => $last?->price,
            'now' => $now === null ? null : [
                'billing' => $now->billing, 'price' => $now->price, 'starts_on' => $now->starts_on->toDateString(),
            ],
            // Paid for ahead: the current period ends here and the next one follows.
            'renewed_from' => $last !== null && $last !== $now ? $last->starts_on->toDateString() : null,
            'renews_from' => $opened ? $this->renewsFrom($madrasa) : null,
            'cancelled' => $cancelled ? ['by' => $last->cancelled_by_name, 'reason' => $last->cancel_reason] : null,
            'can_cancel' => $running && ! $cancelled,
            'can_resume' => $running && $cancelled,
            'periods' => $periods->map(fn (Subscription $period): array => $period->toRow($today))->values()->all(),
        ];
    }

    private function extend(Tenant $madrasa, ?User $actor, string $startsOn, string $endsOn, string $billing, ?string $price, ?string $key = null): Subscription
    {
        $last = $this->last($madrasa);
        if ($last->isOpen($madrasa->today())) {
            // Whoever renews a cancelled plan wants to keep it.
            $this->keep($last);
        }
        $madrasa->forceFill(['access_ends_on' => $endsOn])->save();
        $plan = $madrasa->plan()->firstOrFail();

        return $this->open($madrasa, $actor, $plan, $billing, $price ?? $plan->price($billing), $startsOn, $key);
    }

    private function open(Tenant $madrasa, ?User $actor, ?Plan $plan, ?string $billing, ?string $price, string $startsOn, ?string $key = null): Subscription
    {
        $endsOn = $madrasa->access_ends_on?->toDateString();

        return Subscription::query()->create([
            'tenant_id' => $madrasa->id,
            'plan_id' => $plan?->id,
            'plan_name' => $plan?->name,
            'is_trial' => (bool) $madrasa->is_trial,
            'billing' => $billing,
            'price' => $price,
            'starts_on' => $endsOn === null ? $startsOn : min($startsOn, $endsOn),
            'ends_on' => $endsOn,
            'state' => Subscription::RUNNING,
            'request_key' => $key,
            // Nobody, when someone paid online and the account is gone since.
            'created_by' => $actor?->id,
            'created_by_name' => $actor?->name,
        ]);
    }

    /** The period that runs now or comes last. A madrasa from before this history gets its first one here. */
    private function last(Tenant $madrasa): Subscription
    {
        $last = $madrasa->lastSubscription()->first();
        if ($last !== null) {
            return $last;
        }

        $plan = $madrasa->plan()->first();
        $endsOn = $madrasa->access_ends_on?->toDateString();
        $opened = ($madrasa->approved_at ?? $madrasa->created_at ?? now())->toImmutable()
            ->setTimezone($madrasa->timezone ?: Tenant::TIMEZONE)->toDateString();

        return Subscription::query()->create([
            'tenant_id' => $madrasa->id,
            'plan_id' => $plan?->id,
            'plan_name' => $plan?->name,
            'is_trial' => (bool) $madrasa->is_trial,
            'billing' => $plan === null ? null : Subscription::MONTHLY,
            'price' => $plan?->price(Subscription::MONTHLY),
            'starts_on' => $endsOn === null ? $opened : min($opened, $endsOn),
            'ends_on' => $endsOn,
            'state' => Subscription::RUNNING,
        ]);
    }

    /** Another plan begins today, so what ran ends yesterday and what was to come never begins. */
    private function closeAll(Tenant $madrasa): void
    {
        $today = $madrasa->today();
        $yesterday = CarbonImmutable::parse($today)->subDay()->toDateString();

        foreach (Subscription::query()->where('tenant_id', $madrasa->id)->live()->get() as $period) {
            if ($period->starts_on->toDateString() >= $today) {
                $period->forceFill(['state' => Subscription::UNUSED])->save();
            } elseif ($period->isOpen($today)) {
                $period->forceFill(['state' => Subscription::CHANGED, 'ends_on' => $yesterday])->save();
            }
        }
    }

    /** Brings the periods in line with the last day the madrasa has now, and returns the last of them. */
    private function moveLastDay(Tenant $madrasa): Subscription
    {
        $endsOn = $madrasa->access_ends_on?->toDateString();
        $periods = Subscription::query()->where('tenant_id', $madrasa->id)->live()
            ->latest('starts_on')->latest('id')->get();

        // One that would begin after the new last day never begins.
        while ($endsOn !== null && $periods->count() > 1 && $periods->first()->starts_on->toDateString() > $endsOn) {
            $periods->shift()->forceFill(['state' => Subscription::UNUSED])->save();
        }

        $last = $periods->firstOrFail();
        $last->forceFill([
            'ends_on' => $endsOn,
            'starts_on' => $endsOn === null ? $last->starts_on : min($last->starts_on->toDateString(), $endsOn),
        ])->save();

        return $last;
    }

    private function keep(Subscription $period): void
    {
        $period->forceFill(['state' => Subscription::RUNNING, 'cancelled_at' => null, 'cancelled_by_name' => null, 'cancel_reason' => null])->save();
    }

    /** @return array<string, mixed> */
    private function describe(Tenant $madrasa, Subscription $period): array
    {
        return [
            'plan' => $madrasa->plan_id === null ? null : Plan::query()->find($madrasa->plan_id)?->name,
            'trial' => (bool) $madrasa->is_trial,
            'billing' => $period->billing,
            'price' => $period->price,
            'access_ends_on' => $madrasa->access_ends_on?->toDateString(),
            ...$madrasa->only(self::LIMITS),
        ];
    }

    /**
     * Nothing is written when nothing changed and nothing was said.
     *
     * @param  array<string, mixed>  $before
     */
    private function log(Tenant $madrasa, User $actor, string $action, ?string $note, array $before, Subscription $period): void
    {
        $changes = [];
        foreach ($this->describe($madrasa, $period) as $key => $value) {
            if ($before[$key] !== $value) {
                $changes[$key] = [$before[$key], $value];
            }
        }

        if ($changes !== [] || filled($note) || $action !== 'subscription_changed') {
            PlatformAuditLog::record($actor, $action, $note, $changes, $madrasa);
        }
    }
}

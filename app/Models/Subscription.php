<?php

namespace App\Models;

use App\Models\Concerns\KeepsMoneyRecords;
use App\Models\Concerns\OnPlatform;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One period of a madrasa on the platform: a trial, a plan, or no plan, from one
 * day to another. MadrasaSubscriptions writes it together with the columns of
 * the madrasa, and those columns decide what its people may do.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int|null $plan_id
 * @property string|null $plan_name
 * @property bool $is_trial
 * @property string|null $billing
 * @property string|null $price For one month or one year, as agreed.
 * @property Carbon $starts_on
 * @property Carbon|null $ends_on
 * @property string $state
 * @property Carbon|null $cancelled_at
 * @property string|null $cancelled_by_name
 * @property string|null $cancel_reason
 * @property string|null $request_key
 * @property string|null $created_by_name Null for a period from before this history was kept.
 */
class Subscription extends Model
{
    use KeepsMoneyRecords, OnPlatform;

    public const MONTHLY = 'monthly';

    public const YEARLY = 'yearly';

    public const BILLING = [self::MONTHLY, self::YEARLY];

    /** It runs to its last day. */
    public const RUNNING = 'running';

    /** It runs to its last day and nobody expects it to be renewed. */
    public const CANCELLED = 'cancelled';

    /** Another plan took its place before its last day. */
    public const CHANGED = 'changed';

    /** Another plan or date took its place before it began. */
    public const UNUSED = 'unused';

    public const LIVE = [self::RUNNING, self::CANCELLED];

    protected $fillable = [
        'tenant_id', 'plan_id', 'plan_name', 'is_trial', 'billing', 'price', 'starts_on', 'ends_on', 'state',
        'request_key', 'created_by', 'created_by_name',
    ];

    protected function casts(): array
    {
        return [
            'is_trial' => 'boolean',
            'price' => 'decimal:2',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'cancelled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function madrasa(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    /** @param Builder<self> $query */
    public function scopeLive(Builder $query): void
    {
        $query->whereIn('subscriptions.state', self::LIVE);
    }

    /** Whether it still runs, or will. */
    public function isOpen(string $today): bool
    {
        return in_array($this->state, self::LIVE, true) && ($this->ends_on === null || $this->ends_on->toDateString() >= $today);
    }

    /** @return 'current'|'upcoming'|'ended'|'cancelled'|'changed'|'unused' */
    public function status(string $today): string
    {
        return match (true) {
            $this->state === self::CHANGED => 'changed',
            $this->state === self::UNUSED => 'unused',
            $this->state === self::CANCELLED => 'cancelled',
            ! $this->isOpen($today) => 'ended',
            $this->starts_on->toDateString() > $today => 'upcoming',
            default => 'current',
        };
    }

    /** @return array<string, mixed> one line of the history */
    public function toRow(string $today): array
    {
        return [
            'id' => $this->id,
            'plan' => $this->plan_name,
            'trial' => $this->is_trial,
            'billing' => $this->billing,
            'price' => $this->price,
            'starts_on' => $this->starts_on->toDateString(),
            'ends_on' => $this->ends_on?->toDateString(),
            'status' => $this->status($today),
            'by' => $this->created_by_name,
            'cancelled_by' => $this->state === self::CANCELLED ? $this->cancelled_by_name : null,
            'cancel_reason' => $this->state === self::CANCELLED ? $this->cancel_reason : null,
        ];
    }
}

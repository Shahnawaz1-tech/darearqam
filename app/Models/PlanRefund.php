<?php

namespace App\Models;

use App\Models\Concerns\KeepsMoneyRecords;
use App\Models\Concerns\NumberedById;
use App\Models\Concerns\OnPlatform;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Money the platform owner paid back to a madrasa. PlanBilling keeps the sum on
 * the payment itself.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $plan_payment_id
 * @property int $amount
 * @property Carbon $refunded_on
 * @property string $method
 * @property string|null $reference
 * @property string $reason
 * @property string $request_key
 * @property string|null $recorded_by_name
 * @property Carbon|null $cancelled_at
 * @property string|null $cancelled_by_name
 * @property string|null $cancel_reason
 * @property-read Tenant|null $madrasa
 * @property-read PlanPayment|null $payment
 */
class PlanRefund extends Model
{
    use KeepsMoneyRecords, NumberedById, OnPlatform;

    private const PREFIX = 'R-';

    protected $fillable = [
        'tenant_id', 'plan_payment_id', 'amount', 'refunded_on', 'method', 'reference', 'reason', 'request_key',
        'recorded_by', 'recorded_by_name',
    ];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'refunded_on' => 'date', 'cancelled_at' => 'datetime'];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function madrasa(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    /** @return BelongsTo<PlanPayment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(PlanPayment::class, 'plan_payment_id');
    }

    /** @param Builder<self> $query */
    public function scopeLive(Builder $query): void
    {
        $query->whereNull('plan_refunds.cancelled_at');
    }

    /** @return array<string, mixed> */
    public function toRow(): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number(),
            'date' => $this->refunded_on->toDateString(),
            'amount' => $this->amount,
            'method' => $this->method,
            'reference' => $this->reference,
            'reason' => $this->reason,
            'by' => $this->recorded_by_name,
            'cancelled' => $this->cancelled_at !== null,
        ];
    }
}

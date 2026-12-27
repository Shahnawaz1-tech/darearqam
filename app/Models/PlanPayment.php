<?php

namespace App\Models;

use App\Models\Concerns\KeepsMoneyRecords;
use App\Models\Concerns\NumberedById;
use App\Models\Concerns\OnPlatform;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Money a madrasa paid the platform owner. It belongs to the platform, not to
 * the madrasa's own books. One that the madrasa sent waits until the platform, or
 * a payment gateway, has seen the money, and counts only then.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int|null $invoice_id
 * @property int $amount
 * @property int $refunded The sum of its live refunds. Only PlanBilling writes it.
 * @property Carbon $paid_on
 * @property string $method
 * @property string|null $reference
 * @property string|null $note
 * @property string $request_key
 * @property int|null $recorded_by
 * @property string|null $recorded_by_name
 * @property Carbon|null $cancelled_at
 * @property string|null $cancelled_by_name
 * @property string|null $cancel_reason
 * @property string $state
 * @property bool $from_madrasa
 * @property Carbon|null $checked_at
 * @property string|null $checked_by_name
 * @property string|null $refuse_reason
 * @property string|null $proof_path
 * @property string|null $proof_name
 * @property-read Tenant|null $madrasa
 * @property-read PlanInvoice|null $invoice
 */
class PlanPayment extends Model
{
    use KeepsMoneyRecords, NumberedById, OnPlatform;

    /** The madrasa says it has paid. */
    public const WAITING = 'waiting';

    public const VERIFIED = 'verified';

    /** The money did not arrive, or the details were wrong. */
    public const REFUSED = 'refused';

    public const STATES = [self::WAITING, self::VERIFIED, self::REFUSED];

    private const PREFIX = 'P-';

    protected $attributes = ['state' => self::VERIFIED, 'from_madrasa' => false, 'refunded' => 0];

    protected $fillable = [
        'tenant_id', 'invoice_id', 'amount', 'paid_on', 'method', 'reference', 'note', 'request_key', 'recorded_by', 'recorded_by_name',
        'state', 'from_madrasa', 'checked_at', 'checked_by_name', 'proof_path', 'proof_name',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer', 'refunded' => 'integer', 'paid_on' => 'date', 'from_madrasa' => 'boolean',
            'checked_at' => 'datetime', 'cancelled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function madrasa(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    /** @return BelongsTo<PlanInvoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(PlanInvoice::class);
    }

    /** @return HasMany<PlanRefund, $this> */
    public function refunds(): HasMany
    {
        return $this->hasMany(PlanRefund::class);
    }

    /**
     * The ones that count: seen by the platform and not cancelled.
     *
     * @param  Builder<self>  $query
     */
    public function scopeLive(Builder $query): void
    {
        $query->where('plan_payments.state', self::VERIFIED)->whereNull('plan_payments.cancelled_at');
    }

    /**
     * What really came in, less what was paid back.
     *
     * @param  Builder<self>  $query
     */
    public static function received(Builder $query): int
    {
        return (int) (clone $query)->live()->sum(DB::raw('amount - refunded'));
    }

    /** What can still be paid back. */
    public function refundable(): int
    {
        return $this->state === self::VERIFIED && $this->cancelled_at === null ? $this->amount - $this->refunded : 0;
    }

    /** @return array<string, mixed> one line of a payments list. Load "invoice" and "refunds" first. */
    public function toRow(): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number(),
            'date' => $this->paid_on->toDateString(),
            'amount' => $this->amount,
            'method' => $this->method,
            'reference' => $this->reference,
            'note' => $this->note,
            'by' => $this->recorded_by_name,
            'cancelled' => $this->cancelled_at !== null,
            'cancelledBy' => $this->cancelled_by_name,
            'cancelReason' => $this->cancel_reason,
            'state' => $this->state,
            'fromMadrasa' => $this->from_madrasa,
            'checkedBy' => $this->checked_by_name,
            'refuseReason' => $this->refuse_reason,
            'hasProof' => $this->proof_path !== null,
            'invoice' => $this->invoice === null ? null : ['id' => $this->invoice->id, 'number' => $this->invoice->number()],
            'refundable' => $this->refundable(),
            'refunds' => $this->refunds->map(fn (PlanRefund $refund): array => $refund->toRow())->values()->all(),
        ];
    }

    /**
     * The same line for the madrasa itself, without the names and notes of the
     * platform's own people.
     *
     * @return array<string, mixed>
     */
    public function toMadrasaRow(): array
    {
        return [
            ...$this->toRow(),
            'note' => $this->from_madrasa ? $this->note : null,
            'by' => $this->from_madrasa ? $this->recorded_by_name : null,
            'checkedBy' => null,
            'cancelledBy' => null,
            'refunds' => $this->refunds->whereNull('cancelled_at')
                ->map(fn (PlanRefund $refund): array => [...$refund->toRow(), 'by' => null])->values()->all(),
        ];
    }
}

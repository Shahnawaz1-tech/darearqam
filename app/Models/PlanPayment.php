<?php

namespace App\Models;

use App\Models\Concerns\KeepsMoneyRecords;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Money a madrasa paid the platform owner. It belongs to the platform, not to
 * the madrasa's own books, and never moves the end date by itself.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $amount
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
 * @property-read Tenant|null $madrasa
 */
class PlanPayment extends Model
{
    use KeepsMoneyRecords;

    private const PREFIX = 'P-';

    protected $fillable = [
        'tenant_id', 'amount', 'paid_on', 'method', 'reference', 'note', 'request_key', 'recorded_by', 'recorded_by_name',
    ];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'paid_on' => 'date', 'cancelled_at' => 'datetime'];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function madrasa(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    /** @param Builder<self> $query */
    public function scopeLive(Builder $query): void
    {
        $query->whereNull('plan_payments.cancelled_at');
    }

    public function number(): string
    {
        return self::PREFIX.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    /** The id behind a number like "P-000012", or null for any other text. */
    public static function idFromNumber(string $text): ?int
    {
        return preg_match('/^'.self::PREFIX.'(\d{1,12})$/i', $text, $found) === 1 ? (int) $found[1] : null;
    }

    /** @return array<string, mixed> one line of a payments list */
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
        ];
    }
}

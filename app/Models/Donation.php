<?php

namespace App\Models;

use App\Models\Concerns\KeepsMoneyRecords;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A gift received into a fund, with its receipt number.
 *
 * @property int $id
 * @property int|null $branch_id
 * @property int $fund_id
 * @property string $number
 * @property Carbon $received_on
 * @property string|null $donor_name
 * @property string|null $donor_phone
 * @property int $amount
 * @property string $method
 * @property string|null $reference
 * @property string|null $note
 * @property string|null $recorded_by_name
 * @property Carbon|null $cancelled_at
 * @property string|null $cancelled_by_name
 * @property string|null $cancel_reason
 * @property-read Fund|null $fund
 */
class Donation extends TenantOwnedModel
{
    use KeepsMoneyRecords;

    protected $fillable = [
        'branch_id', 'fund_id', 'number', 'received_on', 'donor_name', 'donor_phone', 'amount', 'method',
        'reference', 'note', 'request_key', 'recorded_by', 'recorded_by_name',
    ];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'branch_id' => 'integer', 'fund_id' => 'integer', 'received_on' => 'date', 'cancelled_at' => 'datetime'];
    }

    /** @return BelongsTo<Fund, $this> */
    public function fund(): BelongsTo
    {
        return $this->belongsTo(Fund::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @param Builder<self> $query */
    public function scopeLive(Builder $query): void
    {
        $query->whereNull('donations.cancelled_at');
    }
}

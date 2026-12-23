<?php

namespace App\Models;

use App\Models\Concerns\KeepsMoneyRecords;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Money moved between the cash box and the bank.
 *
 * @property int $id
 * @property int|null $branch_id
 * @property int $fund_id
 * @property Carbon $moved_on
 * @property string $source
 * @property int $amount
 * @property string|null $reference
 * @property string|null $recorded_by_name
 * @property Carbon|null $cancelled_at
 * @property string|null $cancel_reason
 */
class CashTransfer extends TenantOwnedModel
{
    use KeepsMoneyRecords;

    public const SOURCES = ['cash', 'bank'];

    protected $fillable = ['branch_id', 'fund_id', 'moved_on', 'source', 'amount', 'reference', 'request_key', 'recorded_by_name'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'branch_id' => 'integer', 'fund_id' => 'integer', 'moved_on' => 'date', 'cancelled_at' => 'datetime'];
    }

    /** @return BelongsTo<Fund, $this> */
    public function fund(): BelongsTo
    {
        return $this->belongsTo(Fund::class);
    }

    /** @param Builder<self> $query */
    public function scopeLive(Builder $query): void
    {
        $query->whereNull('cash_transfers.cancelled_at');
    }
}

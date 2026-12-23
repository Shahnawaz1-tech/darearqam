<?php

namespace App\Models;

use App\Models\Concerns\KeepsMoneyRecords;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Money paid out, with its voucher number.
 *
 * @property int $id
 * @property int|null $branch_id
 * @property string $number
 * @property Carbon $spent_on
 * @property string $category
 * @property string|null $payee
 * @property string $description
 * @property int $amount
 * @property string $method
 * @property string|null $reference
 * @property string|null $bill_path
 * @property string|null $bill_name
 * @property string|null $recorded_by_name
 * @property Carbon|null $cancelled_at
 * @property string|null $cancelled_by_name
 * @property string|null $cancel_reason
 * @property-read Fund|null $fund
 */
class Expense extends TenantOwnedModel
{
    use KeepsMoneyRecords;

    protected $fillable = [
        'branch_id', 'fund_id', 'number', 'spent_on', 'category', 'payee', 'description', 'amount', 'method',
        'reference', 'bill_path', 'bill_name', 'request_key', 'recorded_by', 'recorded_by_name',
    ];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'branch_id' => 'integer', 'spent_on' => 'date', 'cancelled_at' => 'datetime'];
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
        $query->whereNull('expenses.cancelled_at');
    }
}

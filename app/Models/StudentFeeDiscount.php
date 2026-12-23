<?php

namespace App\Models;

use App\Models\Concerns\KeepsMoneyRecords;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An amount taken off one bill.
 *
 * @property int $id
 * @property int $invoice_id
 * @property string $reason
 * @property int $amount
 * @property string|null $authorized_by_name
 * @property Carbon|null $cancelled_at
 * @property string|null $cancelled_by_name
 * @property string|null $cancel_reason
 * @property-read StudentFeeInvoice|null $invoice
 */
class StudentFeeDiscount extends TenantOwnedModel
{
    use KeepsMoneyRecords;

    protected $fillable = [
        'student_id', 'invoice_id', 'reason', 'amount', 'authorized_by', 'authorized_by_name', 'request_key',
    ];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'cancelled_at' => 'datetime'];
    }

    /** @return BelongsTo<StudentFeeInvoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(StudentFeeInvoice::class, 'invoice_id');
    }

    /** @param Builder<self> $query */
    public function scopeLive(Builder $query): void
    {
        $query->whereNull('cancelled_at');
    }
}

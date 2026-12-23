<?php

namespace App\Models;

use App\Models\Concerns\KeepsMoneyRecords;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $payment_id
 * @property int $amount
 * @property string $reason
 * @property string|null $reversed_by_name
 * @property Carbon|null $reversed_on
 * @property-read StudentFeePayment|null $payment
 */
class StudentFeePaymentReversal extends TenantOwnedModel
{
    use KeepsMoneyRecords;

    protected $fillable = ['payment_id', 'amount', 'reason', 'reversed_by', 'reversed_by_name', 'reversed_on', 'request_key'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'reversed_on' => 'date'];
    }

    /** @return BelongsTo<StudentFeePayment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(StudentFeePayment::class, 'payment_id');
    }
}

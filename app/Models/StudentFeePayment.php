<?php

namespace App\Models;

use App\Models\Concerns\KeepsMoneyRecords;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $student_id
 * @property int $invoice_id
 * @property int|null $branch_id
 * @property string $receipt_number
 * @property int $amount
 * @property Carbon $paid_at
 * @property string $method
 * @property string|null $reference
 * @property string|null $note
 * @property string|null $recorded_by_name
 * @property string|null $request_key
 * @property string|null $batch
 * @property bool $is_demo
 * @property-read StudentFeeInvoice|null $invoice
 * @property-read Student|null $student
 */
class StudentFeePayment extends TenantOwnedModel
{
    use KeepsMoneyRecords;

    /** How money can be paid. Everything but cash counts as bank. */
    public const METHODS = ['cash', 'bank', 'card', 'mobile', 'other'];

    protected $fillable = [
        'student_id', 'branch_id', 'invoice_id', 'receipt_number', 'amount', 'paid_at', 'method',
        'reference', 'note', 'recorded_by', 'recorded_by_name', 'request_key', 'batch', 'is_demo',
    ];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'paid_at' => 'date', 'is_demo' => 'boolean'];
    }

    /** @return BelongsTo<StudentFeeInvoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(StudentFeeInvoice::class, 'invoice_id');
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    /** @return HasMany<StudentFeePaymentReversal, $this> */
    public function reversals(): HasMany
    {
        return $this->hasMany(StudentFeePaymentReversal::class, 'payment_id');
    }

    /** @return BelongsTo<User, $this> */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}

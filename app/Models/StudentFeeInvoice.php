<?php

namespace App\Models;

use App\Models\Concerns\KeepsMoneyRecords;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A fee bill (challan). This is the one source for what a student owes and has
 * paid. Change it through App\Services\Finance\FeeLedger, which keeps
 * paid_amount and status in step with the payments.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $student_id
 * @property int|null $branch_id
 * @property int|null $fee_id
 * @property string $invoice_number
 * @property string $title
 * @property int $subtotal
 * @property int $discount_amount
 * @property int $late_fee
 * @property int $total
 * @property int $paid_amount
 * @property string $status
 * @property string|null $billing_month
 * @property string|null $charge_key
 * @property string|null $note
 * @property string|null $created_by_name
 * @property string|null $cancelled_by_name
 * @property string|null $cancel_reason
 * @property bool $is_demo
 * @property Carbon|null $due_date
 * @property Carbon|null $overdue_at
 * @property Carbon|null $cancelled_at
 * @property-read int $paid
 * @property-read int $balance
 * @property-read Student|null $student
 */
class StudentFeeInvoice extends TenantOwnedModel
{
    use KeepsMoneyRecords;

    public const STATUSES = ['pending', 'partial', 'paid', 'waived', 'cancelled'];

    /** Bills that still have something to pay. */
    public const OWING = ['pending', 'partial'];

    protected $fillable = [
        'student_id', 'branch_id', 'fee_id', 'invoice_number', 'title', 'subtotal',
        'discount_amount', 'late_fee', 'total', 'paid_amount', 'due_date', 'status', 'note',
        'billing_month', 'charge_key', 'created_by', 'created_by_name', 'is_demo',
    ];

    protected $attributes = ['paid_amount' => 0, 'discount_amount' => 0, 'late_fee' => 0, 'status' => 'pending'];

    protected function casts(): array
    {
        return [
            'subtotal' => 'integer',
            'discount_amount' => 'integer',
            'late_fee' => 'integer',
            'total' => 'integer',
            'paid_amount' => 'integer',
            'due_date' => 'date',
            'overdue_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'is_demo' => 'boolean',
        ];
    }

    /**
     * Archived students stay in the books.
     *
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    /** @return HasMany<StudentFeePayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(StudentFeePayment::class, 'invoice_id');
    }

    /** @return BelongsTo<Fee, $this> */
    public function fee(): BelongsTo
    {
        return $this->belongsTo(Fee::class);
    }

    /** @return HasMany<StudentFeeInvoiceItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(StudentFeeInvoiceItem::class, 'invoice_id');
    }

    /** @return HasMany<StudentFeeDiscount, $this> */
    public function discounts(): HasMany
    {
        return $this->hasMany(StudentFeeDiscount::class, 'invoice_id');
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @param Builder<self> $query */
    public function scopeLive(Builder $query): void
    {
        $query->whereNull('student_fee_invoices.cancelled_at');
    }

    /** @param Builder<self> $query */
    public function scopeOwing(Builder $query): void
    {
        $query->live()->whereIn('student_fee_invoices.status', self::OWING);
    }

    /**
     * Past its due date with something left to pay, part-paid bills included.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOverdue(Builder $query): void
    {
        $query->owing()->whereDate('student_fee_invoices.due_date', '<', app(TenantContext::class)->today()->toDateString());
    }

    /**
     * What a parent or the student sees: no staff names and no notes.
     *
     * @return list<array{id: int, number: string, title: string, amount: int, paid: int, balance: int, status: string, late: bool, dueDate: string|null, receipts: list<array{number: string, amount: int, paidOn: string}>}>
     */
    public static function forFamily(int $studentId, int $limit, int $offset = 0): array
    {
        return array_values(self::query()->live()->where('student_id', $studentId)->with('payments.reversals')
            ->latest('id')->offset($offset)->limit($limit)->get()
            ->map(fn (self $bill): array => [
                'id' => $bill->id,
                'number' => $bill->invoice_number,
                'title' => $bill->title,
                'amount' => $bill->total,
                'paid' => $bill->paid_amount,
                'balance' => $bill->balance,
                'status' => $bill->status,
                'late' => $bill->isOverdue(),
                'dueDate' => $bill->due_date?->toDateString(),
                'receipts' => array_values($bill->payments
                    ->map(fn (StudentFeePayment $payment): array => [
                        'number' => $payment->receipt_number,
                        'amount' => $payment->amount - (int) $payment->reversals->sum('amount'),
                        'paidOn' => $payment->paid_at->toDateString(),
                    ])->filter(fn (array $receipt): bool => $receipt['amount'] > 0)->all()),
            ])->all());
    }

    public function getPaidAttribute(): int
    {
        return $this->paid_amount;
    }

    public function getBalanceAttribute(): int
    {
        return $this->cancelled_at !== null ? 0 : max(0, $this->total - $this->paid_amount);
    }

    /** @return list<array{name: string, amount: int}> What the bill is made of. */
    public function lines(): array
    {
        $items = $this->items->sortBy('id');

        return $items->isEmpty()
            ? [['name' => $this->title, 'amount' => $this->subtotal]]
            : array_values($items->map(fn (StudentFeeInvoiceItem $item): array => ['name' => $item->name, 'amount' => $item->amount])->all());
    }

    /** For exports and prints. The screens have their own words. */
    public function statusLabel(): string
    {
        return match ($this->status) {
            'paid' => __('Paid'),
            'partial' => __('Part paid'),
            'waived' => __('Waived'),
            'cancelled' => __('Cancelled'),
            default => __('Not paid'),
        };
    }

    public function isOverdue(): bool
    {
        return $this->cancelled_at === null
            && in_array($this->status, self::OWING, true)
            && $this->due_date !== null
            && $this->due_date->toDateString() < app(TenantContext::class)->today()->toDateString();
    }
}

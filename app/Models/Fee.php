<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * The fee table used until December 2026. Every row now has a bill in
 * student_fee_invoices, which is the one source for fees. Kept for its history;
 * nothing writes to it any more.
 */
class Fee extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'student_id',
        'title',
        'amount',
        'paid_amount',
        'status',
        'due_date',
        'paid_date',
        'month',
        'note',
        'is_demo',
    ];

    protected $casts = [
        'amount' => 'integer',
        'paid_amount' => 'integer',
        'due_date' => 'date',
        'paid_date' => 'date',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function invoice(): HasOne
    {
        return $this->hasOne(StudentFeeInvoice::class);
    }
}

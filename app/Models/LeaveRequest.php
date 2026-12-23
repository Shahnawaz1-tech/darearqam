<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A student's leave, asked for by the student or a parent.
 *
 * @property int $id
 * @property int $student_id
 * @property int|null $requested_by
 * @property CarbonImmutable $from_date
 * @property CarbonImmutable $to_date
 * @property string $reason
 * @property string $status
 * @property string|null $decision_note
 * @property int|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property CarbonImmutable|null $created_at
 * @property-read Student|null $student
 * @property-read User|null $requester
 * @property-read User|null $decider
 */
class LeaveRequest extends TenantOwnedModel
{
    protected $fillable = [
        'student_id', 'requested_by', 'from_date', 'to_date', 'reason',
        'status', 'decision_note', 'decided_by', 'decided_at',
    ];

    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return [
            'from_date' => 'immutable_date', 'to_date' => 'immutable_date',
            'decided_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /**
     * What the student and parents see.
     *
     * @return array<string, mixed>
     */
    public function forFamily(): array
    {
        return [
            'id' => $this->id,
            'fromDate' => $this->from_date->toDateString(),
            'toDate' => $this->to_date->toDateString(),
            'reason' => $this->reason,
            'status' => $this->status,
            'note' => $this->decision_note,
        ];
    }
}

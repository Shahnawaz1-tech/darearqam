<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Leave of a student, asked for by the student or a parent, or of a teacher or
 * staff member, who asks for it alone.
 *
 * @property int $id
 * @property int|null $student_id Filled for a student.
 * @property int|null $user_id Filled for a teacher or staff member.
 * @property int|null $requested_by
 * @property CarbonImmutable $from_date
 * @property CarbonImmutable $to_date
 * @property string $reason
 * @property string|null $remarks Anything else the madrasa should know.
 * @property string $status
 * @property string|null $decision_note
 * @property int|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property string|null $document_path In private storage.
 * @property string|null $document_name
 * @property CarbonImmutable|null $created_at
 * @property-read Student|null $student
 * @property-read User|null $user
 * @property-read User|null $requester
 * @property-read User|null $decider
 */
class LeaveRequest extends TenantOwnedModel
{
    protected $fillable = [
        'student_id', 'user_id', 'requested_by', 'from_date', 'to_date', 'reason', 'remarks', 'document_path', 'document_name',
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

    /** @return BelongsTo<User, $this> The teacher or staff member the leave is for. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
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
            'remarks' => $this->remarks,
            'status' => $this->status,
            'note' => $this->decision_note,
            'document' => $this->document_path === null ? null : [
                'name' => $this->document_name, 'url' => route('leave.document', $this->id),
            ],
        ];
    }
}

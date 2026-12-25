<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A request to change saved attendance. It changes nothing until it is approved.
 *
 * @property int $id
 * @property int|null $student_id Filled for a student.
 * @property int|null $user_id Filled for a teacher or staff member.
 * @property int|null $class_id
 * @property Carbon $date
 * @property string $session
 * @property string|null $current_status What was saved when it was asked. Null: nothing.
 * @property string $requested_status
 * @property string|null $check_in
 * @property string|null $check_out
 * @property string $reason
 * @property string $status
 * @property int|null $requested_by
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property string|null $decision_note
 * @property Carbon|null $created_at
 * @property-read Student|null $student
 * @property-read User|null $user
 * @property-read MadrasaClass|null $class
 * @property-read User|null $requester
 * @property-read User|null $decider
 */
class AttendanceCorrection extends TenantOwnedModel
{
    public const STATUSES = ['pending', 'approved', 'rejected'];

    protected $fillable = [
        'student_id', 'user_id', 'class_id', 'date', 'session', 'current_status', 'requested_status',
        'check_in', 'check_out', 'reason', 'status', 'requested_by', 'decided_by', 'decided_at', 'decision_note',
    ];

    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return ['date' => 'date', 'decided_at' => 'datetime'];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<MadrasaClass, $this> */
    public function class(): BelongsTo
    {
        return $this->belongsTo(MadrasaClass::class, 'class_id');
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
}

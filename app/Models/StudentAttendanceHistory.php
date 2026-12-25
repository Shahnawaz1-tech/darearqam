<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Every change of a student's attendance. Rows are only added.
 *
 * @property int $id
 * @property int $student_id
 * @property int $class_id
 * @property Carbon $date
 * @property string $session
 * @property string|null $previous_status
 * @property string $new_status "removed" when the record was deleted
 * @property string|null $reason
 * @property string|null $source
 * @property array<string, array{0: string|null, 1: string|null}>|null $details
 * @property int|null $correction_id
 * @property int|null $leave_request_id
 * @property int|null $changed_by
 * @property Carbon|null $created_at
 * @property-read Student|null $student
 * @property-read MadrasaClass|null $class
 * @property-read User|null $changedBy
 */
class StudentAttendanceHistory extends TenantOwnedModel
{
    protected $fillable = [
        'tenant_id', 'student_id', 'class_id', 'date', 'session',
        'previous_status', 'new_status', 'reason', 'source', 'details', 'correction_id', 'leave_request_id', 'changed_by',
    ];

    protected function casts(): array
    {
        return ['date' => 'date', 'details' => 'array'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function class(): BelongsTo
    {
        return $this->belongsTo(MadrasaClass::class, 'class_id');
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}

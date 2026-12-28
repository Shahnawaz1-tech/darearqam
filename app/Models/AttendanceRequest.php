<?php

namespace App\Models;

use Illuminate\Support\Carbon;

/**
 * A register that is due: whom it was asked of, how often, and whether it came.
 *
 * @property int $id
 * @property int $class_id
 * @property int $section_key The section, or 0 for students without one.
 * @property Carbon $date
 * @property string $session
 * @property string $status
 * @property list<int>|null $teacher_ids
 * @property int $reminders
 * @property Carbon|null $last_reminded_at
 * @property Carbon|null $overdue_at
 * @property Carbon|null $finished_at
 */
class AttendanceRequest extends TenantOwnedModel
{
    public const PENDING = 'pending';

    public const OVERDUE = 'overdue';

    public const SUBMITTED = 'submitted';

    protected $fillable = ['class_id', 'section_key', 'date', 'session', 'status', 'teacher_ids', 'reminders', 'last_reminded_at', 'overdue_at', 'finished_at'];

    protected $attributes = ['status' => self::PENDING, 'reminders' => 0];

    protected function casts(): array
    {
        return [
            'date' => 'date', 'section_key' => 'integer', 'reminders' => 'integer', 'teacher_ids' => 'array',
            'last_reminded_at' => 'datetime', 'overdue_at' => 'datetime', 'finished_at' => 'datetime',
        ];
    }
}

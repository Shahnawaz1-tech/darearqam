<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One use of the scanner, also when it was refused. The code on the card is
 * never kept here.
 *
 * @property int $id
 * @property int|null $student_id
 * @property int|null $user_id
 * @property Carbon $date
 * @property string|null $session
 * @property string $direction
 * @property string $method
 * @property string $outcome
 * @property string|null $reason
 * @property int|null $scanned_by
 * @property Carbon|null $created_at
 * @property-read Student|null $student
 * @property-read User|null $user
 */
class AttendanceScan extends TenantOwnedModel
{
    protected $fillable = ['credential_id', 'student_id', 'user_id', 'date', 'session', 'direction', 'method', 'outcome', 'reason', 'scanned_by'];

    protected function casts(): array
    {
        return ['date' => 'date'];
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
}

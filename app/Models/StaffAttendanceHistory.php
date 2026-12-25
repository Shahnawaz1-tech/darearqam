<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Every change of a teacher's or staff member's attendance. Rows are only added.
 *
 * @property int $id
 * @property int $user_id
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
 * @property-read User|null $user
 * @property-read User|null $changedBy
 */
class StaffAttendanceHistory extends TenantOwnedModel
{
    protected $fillable = [
        'user_id', 'date', 'session', 'previous_status', 'new_status', 'reason', 'source',
        'details', 'correction_id', 'leave_request_id', 'changed_by',
    ];

    protected function casts(): array
    {
        return ['date' => 'date', 'details' => 'array'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}

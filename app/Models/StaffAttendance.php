<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One teacher or staff member in one session of one day.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $user_id
 * @property Carbon $date
 * @property string $session
 * @property string $status
 * @property string|null $note
 * @property string|null $check_in
 * @property string|null $check_out
 * @property string|null $role_snapshot
 * @property string|null $source
 * @property int|null $leave_request_id
 * @property int|null $marked_by
 * @property Carbon|null $marked_at
 * @property-read User $user
 * @property-read User|null $markedBy
 */
class StaffAttendance extends Model
{
    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope);
    }

    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'user_id',
        'date',
        'session',
        'status',
        'note',
        'check_in',
        'check_out',
        'role_snapshot',
        'source',
        'leave_request_id',
        'marked_by',
        'marked_at',
    ];

    protected $casts = [
        'date' => 'date',
        'marked_at' => 'datetime',
    ];

    /** @return Attribute<Carbon, string> A day without a time, on every database, so that the unique index holds. */
    protected function date(): Attribute
    {
        return Attribute::set(fn (\DateTimeInterface|string $date): string => Carbon::parse($date)->toDateString());
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function markedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'marked_by');
    }
}

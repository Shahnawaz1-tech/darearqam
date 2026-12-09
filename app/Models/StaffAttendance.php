<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Models\Scopes\TenantScope;

class StaffAttendance extends Model
{
    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());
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
        'marked_by',
        'marked_at',
    ];

    protected $casts = [
        'date'      => 'date',
        'marked_at' => 'datetime',
    ];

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

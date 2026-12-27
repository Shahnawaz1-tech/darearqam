<?php

namespace App\Models;

use App\Models\Concerns\OnPlatform;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Deliberately not tenant-scoped: the invited person is not yet a member, so
 * callers must filter by their email or by an authorized madrasa.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $email
 * @property string $role
 * @property int|null $invited_by
 * @property Carbon $expires_at
 * @property Carbon|null $accepted_at
 * @property Carbon|null $declined_at
 */
class TenantInvitation extends Model
{
    use OnPlatform;

    public const VALID_DAYS = 7;

    protected $fillable = [
        'tenant_id', 'email', 'role', 'invited_by', 'expires_at', 'accepted_at', 'declined_at',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'declined_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function scopePending(Builder $query): void
    {
        $query->whereNull('accepted_at')->whereNull('declined_at')->where('expires_at', '>', now())
            ->whereHas('tenant', fn (Builder $tenant) => $tenant->whereNotIn('status', Tenant::GONE));
    }

    public function scopeForUser(Builder $query, User $user): void
    {
        $query->where('email', mb_strtolower($user->email));
    }
}

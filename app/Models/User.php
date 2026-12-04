<?php

namespace App\Models;

use App\Tenancy\TenantContext;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property bool $is_parent_account
 * @property string $registration_status
 * @property string|null $registration_role
 * @property int|null $registration_tenant_id
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read TenantMembership $pivot
 */
#[Fillable(['name', 'email', 'phone', 'password'])]
#[Hidden([
    'password',
    'phone',
    'is_parent_account',
    'is_active',
    'must_change_password',
    'registration_tenant_id',
    'approved_by',
    'rejected_by',
    'rejection_reason',
    'suspension_reason',
    'avatar_path',
    'two_factor_secret',
    'two_factor_recovery_codes',
    'remember_token',
])]
class User extends Authenticatable implements MustVerifyEmail
{
    protected $appends = ['avatar'];

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The tenants this user can access.
     *
     * @return BelongsToMany<Tenant, $this, TenantMembership, 'pivot'>
     */
    public function tenants(): BelongsToMany
    {
        return $this->belongsToMany(Tenant::class)
            ->using(TenantMembership::class)
            ->withPivot('role')
            ->withTimestamps()
            ->orderBy('tenants.name');
    }

    /**
     * A platform admin is a user who owns at least one tenant (madrasa).
     * This gates platform-wide administration routes.
     */
    public function isPlatformAdmin(): bool
    {
        return $this->tenants()
            ->wherePivot('role', Tenant::ROLE_OWNER)
            ->exists();
    }

    /**
     * A madrasa admin is a user who is an owner or admin of the current tenant.
     */
    public function isMadrasaAdmin(): bool
    {
        $current = app(TenantContext::class)->current();

        if ($current === null) {
            return false;
        }

        return $this->tenants()
            ->whereKey($current->getKey())
            ->wherePivotIn('role', [Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN])
            ->exists();
    }

    public function isTenantAccountant(): bool
    {
        $current = app(TenantContext::class)->current();

        return $current !== null
            && $this->tenants()
                ->whereKey($current->getKey())
                ->wherePivot('role', Tenant::ROLE_ACCOUNTANT)
                ->exists();
    }

    public function isBranchAdmin(): bool
    {
        $current = app(TenantContext::class)->current();

        return $current !== null
            && $this->tenants()
                ->whereKey($current->getKey())
                ->wherePivot('role', Tenant::ROLE_BRANCH_ADMIN)
                ->exists();
    }

    public function isBranchStaff(): bool
    {
        return in_array((string) $this->getAttribute('role'), ['branch_staff', 'staff'], true);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function getAvatarAttribute(): ?string
    {
        if (! $this->avatar_path) {
            return null;
        }

        return '/storage/'.ltrim($this->avatar_path, '/');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'is_parent_account' => 'boolean',
            'is_active' => 'boolean',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'must_change_password' => 'boolean',
            'password' => 'hashed',
        ];
    }
}

<?php

namespace App\Models;

use App\Enums\PlatformRole;
use App\Models\Concerns\OnPlatform;
use App\Support\BranchMembership;
use App\Support\LocaleManager;
use App\Tenancy\TenantContext;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $locale
 * @property string|null $phone
 * @property bool $is_parent_account
 * @property string|null $platform_role What someone other than the owner does on the platform. See platformRole().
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
#[Fillable(['name', 'email', 'phone', 'password', 'locale'])]
#[Hidden([
    'password',
    'phone',
    'is_parent_account',
    'is_platform_admin',
    'platform_role',
    'is_active',
    'must_change_password',
    'avatar_path',
    'two_factor_secret',
    'two_factor_recovery_codes',
    'two_factor_confirmed_at',
    'remember_token',
])]
class User extends Authenticatable implements HasLocalePreference, MustVerifyEmail
{
    protected $appends = ['avatar'];

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, OnPlatform, TwoFactorAuthenticatable;

    /** The language of their emails: their own, else that of their madrasa. Null means that of the server. */
    public function preferredLocale(): ?string
    {
        $language = LocaleManager::isSupported($this->locale)
            ? $this->locale
            : $this->tenants()->whereNotNull('tenants.default_locale')->value('tenants.default_locale');

        return LocaleManager::isSupported($language) ? $language : null;
    }

    /**
     * The tenants this user can access.
     *
     * @return BelongsToMany<Tenant, $this, TenantMembership, 'pivot'>
     */
    public function tenants(): BelongsToMany
    {
        return $this->belongsToMany(Tenant::class)
            ->using(TenantMembership::class)
            ->withPivot('role', 'branch_id', 'suspended_at', 'suspension_reason')
            ->withTimestamps()
            ->orderBy('tenants.name');
    }

    /**
     * The platform's owner. Platform access is explicit and independent of
     * tenant membership roles.
     */
    public function isPlatformAdmin(): bool
    {
        return (bool) $this->getAttribute('is_platform_admin');
    }

    /** What this person does on the platform, or null. The column can never make an owner. */
    public function platformRole(): ?PlatformRole
    {
        if ($this->isPlatformAdmin()) {
            return PlatformRole::Owner;
        }
        $role = PlatformRole::tryFrom((string) $this->getAttribute('platform_role'));

        return in_array($role, PlatformRole::STAFF, true) ? $role : null;
    }

    /**
     * The owner, and the staff who also deal with money or help madrasas.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOnPlatform(Builder $query, PlatformRole ...$roles): void
    {
        $query->where('is_active', true)->where(fn (Builder $people) => $people->where('is_platform_admin', true)
            ->orWhereIn('platform_role', array_column($roles, 'value')));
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

    /**
     * The branch in the current madrasa, read from the membership. The old
     * users.branch_id column is no longer read; with no madrasa there is no branch.
     *
     * @return Attribute<int|null, int|null>
     */
    protected function branchId(): Attribute
    {
        return Attribute::make(get: function (): ?int {
            $tenant = app(TenantContext::class)->current();

            return $tenant === null || $this->getKey() === null
                ? null
                : app(BranchMembership::class)->of($this, (int) $tenant->getKey());
        });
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
            'locale' => 'string',
            'email_verified_at' => 'datetime',
            'is_parent_account' => 'boolean',
            'is_platform_admin' => 'boolean',
            'two_factor_confirmed_at' => 'datetime',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'password' => 'hashed',
        ];
    }
}

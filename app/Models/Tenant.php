<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property string|null $logo_path
 * @property string|null $default_locale
 * @property array{lines_per_page?: int, sabqi_window_days?: int, grade_thresholds?: array{excellent?: int, good?: int}}|null $hifz_settings
 * @property array<string, mixed>|null $result_settings
 * @property-read TenantMembership $pivot
 */
#[Fillable([
    'name',
    'logo_path',
    'tagline',
    'contact_email',
    'contact_phone',
    'address',
    'timezone',
    'default_locale',
    'hifz_settings',
    'attendance_alert_settings',
    'result_settings',
])]
class Tenant extends Model
{
    protected function casts(): array
    {
        return [
            'hifz_settings' => 'array',
            'attendance_alert_settings' => 'array',
            'result_settings' => 'array',
        ];
    }

    public const ROLE_OWNER = 'owner';

    public const ROLE_ADMIN = 'admin';

    public const ROLE_MEMBER = 'member';

    public const ROLE_STAFF = 'staff';

    public const ROLE_STUDENT = 'student';

    public const ROLE_PARENT = 'parent';

    public const ROLE_ACCOUNTANT = 'accountant';

    public const ROLE_BRANCH_ADMIN = 'branch_admin';

    public const ROLE_COMPUTER_OPERATOR = 'computer_operator';

    /**
     * @return BelongsToMany<User, $this, TenantMembership, 'pivot'>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->using(TenantMembership::class)
            ->withPivot('role', 'branch_id')
            ->withTimestamps()
            ->orderBy('users.name');
    }
}

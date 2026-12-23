<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * @property int $tenant_id
 * @property int $user_id
 * @property string $role
 * @property int|null $branch_id
 * @property string|null $suspended_at
 * @property string|null $suspension_reason
 */
class TenantMembership extends Pivot {}

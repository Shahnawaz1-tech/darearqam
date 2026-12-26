<?php

namespace App\Models;

use App\Models\Scopes\TenantScope;
use App\Services\PlanLimits;
use Database\Factories\BranchFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['name', 'is_active', 'tenant_id'])]
class Branch extends Model
{
    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope);

        // Only branches in use take a place in the plan.
        $check = function (Branch $branch): void {
            app(PlanLimits::class)->ensureRoom((int) $branch->tenant_id, PlanLimits::BRANCH);
        };
        static::creating(function (Branch $branch) use ($check): void {
            if ($branch->getAttribute('is_active') ?? true) {
                $check($branch);
            }
        });
        static::updating(function (Branch $branch) use ($check): void {
            if ($branch->isDirty('is_active') && $branch->is_active) {
                $check($branch);
            }
        });
    }

    /** @use HasFactory<BranchFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function madrasa(): BelongsTo
    {
        return $this->belongsTo(Madrasa::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'tenant_user');
    }
}

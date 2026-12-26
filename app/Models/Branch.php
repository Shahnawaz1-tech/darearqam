<?php

namespace App\Models;

use App\Models\Scopes\TenantScope;
use App\Services\PlanLimits;
use App\Tenancy\PlatformDatabase;
use Database\Factories\BranchFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use LogicException;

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
        // Without a branch a person sees the whole madrasa, so it never disappears from under
        // someone. Memberships can be in another database: no link between the tables says this.
        static::deleting(function (Branch $branch): void {
            if ($branch->hasMembers()) {
                throw new LogicException('People still belong to this branch.');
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

    public function hasMembers(): bool
    {
        return PlatformDatabase::table('tenant_user')->where('tenant_id', $this->tenant_id)->where('branch_id', $this->id)->exists();
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'tenant_user')->wherePivot('tenant_id', $this->tenant_id);
    }
}

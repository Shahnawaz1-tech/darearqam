<?php

namespace App\Models;

use Database\Factories\BranchFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\Scopes\TenantScope;

#[Fillable(['name', 'is_active', 'tenant_id'])]
class Branch extends Model
{

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());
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

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}

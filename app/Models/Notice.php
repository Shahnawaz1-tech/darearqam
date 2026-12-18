<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Models\Scopes\TenantScope;

class Notice extends Model
{

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());
    }

    use BelongsToTenant;

    protected $fillable = ['title', 'body', 'type', 'is_published', 'published_at', 'created_by', 'is_demo'];

    protected $casts = [
        'is_published' => 'boolean',
        'published_at' => 'date',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopePublished($query)
    {
        return $query->where('is_published', true);
    }
}

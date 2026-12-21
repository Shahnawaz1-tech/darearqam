<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MadrasaRuleVersion extends Model
{
    protected $fillable = [
        'tenant_id', 'title', 'description', 'version_number', 'status',
        'effective_date', 'published_at', 'published_by', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'effective_date' => 'date:Y-m-d',
            'published_at' => 'datetime',
        ];
    }

    public function rules(): HasMany
    {
        return $this->hasMany(MadrasaRuleItem::class)->orderBy('rule_number');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }
}

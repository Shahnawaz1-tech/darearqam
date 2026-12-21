<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MadrasaRuleItem extends Model
{
    protected $fillable = [
        'rule_number', 'title', 'content_ur', 'content_en', 'content_ar', 'is_active',
    ];

    protected function casts(): array
    {
        return ['rule_number' => 'integer', 'is_active' => 'boolean'];
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(MadrasaRuleVersion::class, 'madrasa_rule_version_id');
    }
}

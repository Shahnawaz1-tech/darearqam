<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SyllabusCoverageLog extends TenantOwnedModel
{
    public $timestamps = false;

    protected $fillable = ['coverage_id', 'changed_by', 'old_values', 'new_values', 'created_at'];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function coverage(): BelongsTo
    {
        return $this->belongsTo(SyllabusCoverage::class, 'coverage_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}

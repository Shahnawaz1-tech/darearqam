<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class SyllabusCoverage extends TenantOwnedModel
{
    use HasFactory;

    protected $fillable = [
        'syllabus_target_id', 'teacher_id', 'completed_from', 'completed_to',
        'status', 'remarks', 'entered_by', 'source', 'submitted_at',
    ];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime'];
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(SyllabusTarget::class, 'syllabus_target_id');
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function enteredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by');
    }

    /** @return HasMany<SyllabusCoverageLog, $this> */
    public function auditLogs(): HasMany
    {
        return $this->hasMany(SyllabusCoverageLog::class, 'coverage_id');
    }
}

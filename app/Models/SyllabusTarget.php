<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class SyllabusTarget extends TenantOwnedModel
{
    use SoftDeletes;
    use HasFactory;

    protected $fillable = [
        'academic_year_id', 'term', 'class_id', 'subject_id', 'from_unit',
        'to_unit', 'description', 'created_by', 'locked_by', 'locked_at',
    ];

    protected function casts(): array
    {
        return ['locked_at' => 'datetime'];
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class, 'academic_year_id');
    }

    public function madrasaClass(): BelongsTo
    {
        return $this->belongsTo(MadrasaClass::class, 'class_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function locker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'locked_by');
    }

    /** @return HasMany<SyllabusCoverage, $this> */
    public function coverages(): HasMany
    {
        return $this->hasMany(SyllabusCoverage::class);
    }
}

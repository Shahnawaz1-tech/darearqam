<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class AcademicSession extends TenantOwnedModel
{
    protected $fillable = [
        'name', 'code', 'hijri_label', 'starts_at', 'ends_at',
        'admissions_open_at', 'admissions_close_at', 'description',
        'is_active', 'is_current',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'date',
            'ends_at' => 'date',
            'admissions_open_at' => 'date',
            'admissions_close_at' => 'date',
            'is_active' => 'boolean',
            'is_current' => 'boolean',
        ];
    }

    public function classes(): HasMany
    {
        return $this->hasMany(MadrasaClass::class, 'academic_session_id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(StudentEnrollment::class, 'academic_session_id');
    }

    public function students(): HasMany
    {
        return $this->hasMany(Student::class, 'academic_session_id');
    }

    public function admissionsAreOpen(?Carbon $date = null): bool
    {
        $date ??= today();

        return $this->is_active
            && ($this->admissions_open_at === null || $date->greaterThanOrEqualTo($this->admissions_open_at))
            && ($this->admissions_close_at === null || $date->lessThanOrEqualTo($this->admissions_close_at));
    }

    public function operationalStatus(?Carbon $date = null): string
    {
        if (! $this->is_active) {
            return 'inactive';
        }

        $date ??= today();

        if ($this->starts_at !== null && $date->lessThan($this->starts_at)) {
            return 'upcoming';
        }

        if ($this->ends_at !== null && $date->greaterThan($this->ends_at)) {
            return 'completed';
        }

        return 'active';
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeCurrent(Builder $query): Builder
    {
        return $query->where('is_current', true);
    }
}

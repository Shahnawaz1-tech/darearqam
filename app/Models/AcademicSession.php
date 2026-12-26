<?php

namespace App\Models;

use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $code
 * @property string|null $hijri_label
 * @property CarbonImmutable|null $starts_at
 * @property CarbonImmutable|null $ends_at
 * @property CarbonImmutable|null $admissions_open_at
 * @property CarbonImmutable|null $admissions_close_at
 * @property string|null $description
 * @property bool $is_active
 * @property bool $is_current
 * @property CarbonImmutable|null $closed_at
 * @property int|null $closed_by
 * @property CarbonImmutable|null $archived_at
 */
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
            'closed_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    /** @return HasMany<MadrasaClass, $this> */
    public function classes(): HasMany
    {
        return $this->hasMany(MadrasaClass::class, 'academic_session_id');
    }

    /** @return HasMany<StudentEnrollment, $this> */
    public function enrollments(): HasMany
    {
        return $this->hasMany(StudentEnrollment::class, 'academic_session_id');
    }

    /** @return HasMany<Student, $this> */
    public function students(): HasMany
    {
        return $this->hasMany(Student::class, 'academic_session_id');
    }

    /** Without a date it is today in the madrasa, not on the server, that counts. */
    public function admissionsAreOpen(?Carbon $date = null): bool
    {
        $date ??= Carbon::parse(app(TenantContext::class)->today()->toDateString());

        return $this->is_active
            && ($this->admissions_open_at === null || $date->greaterThanOrEqualTo($this->admissions_open_at))
            && ($this->admissions_close_at === null || $date->lessThanOrEqualTo($this->admissions_close_at));
    }

    /**
     * archived, completed (closed), inactive, upcoming, ended (the last day has
     * passed but nobody closed it yet) or active. Without a date it is today in
     * the madrasa, not on the server, that counts.
     */
    public function operationalStatus(?Carbon $date = null): string
    {
        if ($this->archived_at !== null) {
            return 'archived';
        }
        if ($this->closed_at !== null) {
            return 'completed';
        }
        if (! $this->is_active) {
            return 'inactive';
        }

        $date ??= Carbon::parse(app(TenantContext::class)->today()->toDateString());

        if ($this->starts_at !== null && $date->lessThan($this->starts_at)) {
            return 'upcoming';
        }

        if ($this->ends_at !== null && $date->greaterThan($this->ends_at)) {
            return 'ended';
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

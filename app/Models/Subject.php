<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $class_id
 * @property string $name
 * @property string|null $code
 * @property string|null $description
 * @property string|null $category
 * @property int|null $weekly_periods
 * @property int|null $teacher_id
 * @property-read MadrasaClass $class
 * @property-read User|null $teacher
 * @property bool $is_active
 * @property int $total_marks
 * @property int $passing_marks
 */
class Subject extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'class_id', 'name', 'code', 'description', 'category', 'weekly_periods',
        'teacher_id', 'is_active', 'total_marks', 'passing_marks',
        'unit_type', 'total_units', 'is_demo',
    ];

    protected $casts = [
        'total_marks' => 'integer',
        'passing_marks' => 'integer',
        'weekly_periods' => 'integer',
        'is_active' => 'boolean',
        'total_units' => 'integer',
    ];

    /** @return BelongsTo<MadrasaClass, $this> */
    public function class(): BelongsTo
    {
        return $this->belongsTo(MadrasaClass::class, 'class_id');
    }

    /** @return BelongsTo<User, $this> */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function classes(): BelongsToMany
    {
        return $this->belongsToMany(MadrasaClass::class, 'class_subject', 'subject_id', 'class_id')
            ->withTimestamps();
    }

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'student_subject', 'subject_id', 'student_id')
            ->withTimestamps();
    }

    public function teachers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'teacher_subject', 'subject_id', 'teacher_id')
            ->withTimestamps();
    }

    /** @return HasMany<SyllabusTarget, $this> */
    public function syllabusTargets(): HasMany
    {
        return $this->hasMany(SyllabusTarget::class);
    }

    /** @return HasMany<Result, $this> */
    public function results(): HasMany
    {
        return $this->hasMany(Result::class);
    }

    /**
     * @param  Builder<Subject>  $query
     * @return Builder<Subject>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}

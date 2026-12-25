<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $class_id
 * @property int|null $branch_id
 * @property int|null $teacher_id
 * @property int|null $assistant_teacher_id
 * @property string $name
 * @property string|null $code
 * @property string|null $room_number
 * @property int|null $capacity
 * @property string|null $description
 * @property int $sort_order
 * @property bool $is_active
 * @property CarbonImmutable|null $archived_at
 * @property-read MadrasaClass|null $class
 * @property-read User|null $teacher
 * @property-read User|null $assistantTeacher
 */
class StudentSection extends TenantOwnedModel
{
    protected $fillable = [
        'branch_id', 'class_id', 'teacher_id', 'assistant_teacher_id', 'name', 'code', 'room_number',
        'capacity', 'description', 'sort_order', 'is_active',
    ];

    protected static function booted(): void
    {
        // A section in use is never in the archive.
        static::saving(function (StudentSection $section): void {
            if ($section->is_active) {
                $section->archived_at = null;
            }
        });
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer', 'archived_at' => 'datetime'];
    }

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

    /** @return BelongsTo<User, $this> */
    public function assistantTeacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assistant_teacher_id');
    }

    /** @return HasMany<Student, $this> */
    public function students(): HasMany
    {
        return $this->hasMany(Student::class, 'section_id');
    }

    /** @return HasMany<StudentEnrollment, $this> */
    public function enrollments(): HasMany
    {
        return $this->hasMany(StudentEnrollment::class, 'section_id');
    }

    /** @return HasMany<Attendance, $this> */
    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class, 'section_id');
    }

    /** With students, enrollments or attendance it stays in its class. */
    public function hasHistory(): bool
    {
        return $this->students()->exists() || $this->enrollments()->exists() || $this->attendances()->exists();
    }
}

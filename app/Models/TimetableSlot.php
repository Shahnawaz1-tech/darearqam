<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One period in the week. Weekday 0 is Sunday. Without a section it is for the
 * whole class.
 *
 * @property int $id
 * @property int $class_id
 * @property int|null $section_id
 * @property int|null $subject_id
 * @property int|null $teacher_id
 * @property int $weekday
 * @property string $starts_at
 * @property string $ends_at
 * @property string|null $room
 * @property string|null $live_url
 * @property-read MadrasaClass|null $class
 * @property-read StudentSection|null $section
 * @property-read Subject|null $subject
 * @property-read Course|null $course
 * @property-read User|null $teacher
 */
class TimetableSlot extends TenantOwnedModel
{
    protected $fillable = [
        'class_id', 'section_id', 'subject_id', 'course_id', 'weekday', 'starts_at', 'ends_at',
        'room', 'topic', 'teacher_id', 'live_url',
    ];

    protected function casts(): array
    {
        return ['weekday' => 'integer'];
    }

    /** @return BelongsTo<MadrasaClass, $this> */
    public function class(): BelongsTo
    {
        return $this->belongsTo(MadrasaClass::class, 'class_id');
    }

    /** @return BelongsTo<StudentSection, $this> */
    public function section(): BelongsTo
    {
        return $this->belongsTo(StudentSection::class, 'section_id');
    }

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<User, $this> */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }
}

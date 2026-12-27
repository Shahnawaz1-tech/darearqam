<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Work set for a class, or for one of its sections.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $class_id
 * @property int|null $section_id
 * @property int|null $subject_id
 * @property int|null $course_id
 * @property int|null $created_by
 * @property string $title
 * @property string|null $description
 * @property CarbonImmutable|null $due_at The end of the last day, in UTC.
 * @property string|null $attachment_path
 * @property int|null $total_marks
 * @property-read MadrasaClass|null $class
 * @property-read StudentSection|null $section
 * @property-read Subject|null $subject
 * @property-read Course|null $course
 * @property-read User|null $creator
 */
class Homework extends TenantOwnedModel
{
    protected $fillable = [
        'class_id', 'section_id', 'subject_id', 'course_id', 'created_by',
        'title', 'description', 'due_at', 'attachment_path', 'total_marks',
    ];

    protected function casts(): array
    {
        return ['due_at' => 'immutable_datetime', 'total_marks' => 'integer'];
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
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<HomeworkSubmission, $this> */
    public function submissions(): HasMany
    {
        return $this->hasMany(HomeworkSubmission::class);
    }

    /** Older homework does not say who set it, so any teacher of the class may change it. */
    public function isBy(User $user): bool
    {
        return $this->created_by === null || $this->created_by === $user->id;
    }

    public function isFor(Student $student): bool
    {
        return $student->class_id !== null
            && $this->class_id === (int) $student->class_id
            && ($this->section_id === null || $this->section_id === (int) $student->section_id);
    }
}

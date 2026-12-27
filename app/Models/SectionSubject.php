<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A subject in one section: that the class learns it only there, that another
 * teacher takes it there, or both. Without such a row the section does what the
 * whole class does.
 *
 * @property int $id
 * @property int $section_id
 * @property int $subject_id
 * @property int|null $teacher_id Empty: the teacher of the subject.
 * @property bool $is_limit
 * @property-read StudentSection $section
 * @property-read Subject $subject
 * @property-read User|null $teacher
 */
class SectionSubject extends TenantOwnedModel
{
    protected $table = 'section_subject';

    protected $fillable = ['section_id', 'subject_id', 'teacher_id', 'is_limit'];

    protected function casts(): array
    {
        return ['is_limit' => 'boolean'];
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

    /** @return BelongsTo<User, $this> */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }
}

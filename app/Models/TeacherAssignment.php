<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Who had which role in a class, from when until when.
 *
 * @property int $id
 * @property int $user_id
 * @property int $class_id
 * @property int|null $section_id
 * @property int|null $subject_id
 * @property string $role See ROLES.
 * @property CarbonImmutable|null $started_on Unknown for a role that is older than this history.
 * @property CarbonImmutable|null $ended_on
 * @property int|null $assigned_by
 * @property int|null $ended_by
 * @property-read User|null $teacher
 * @property-read MadrasaClass|null $class
 * @property-read StudentSection|null $section
 * @property-read Subject|null $subject
 */
class TeacherAssignment extends TenantOwnedModel
{
    /** "teacher" is the plain right to work in a class, without a role in it. */
    public const ROLES = ['class_teacher', 'section_teacher', 'assistant_teacher', 'subject_teacher', 'teacher'];

    protected $fillable = ['user_id', 'class_id', 'section_id', 'subject_id', 'role', 'started_on', 'ended_on', 'assigned_by', 'ended_by'];

    protected function casts(): array
    {
        return ['started_on' => 'date', 'ended_on' => 'date'];
    }

    /** @return BelongsTo<User, $this> */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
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
}

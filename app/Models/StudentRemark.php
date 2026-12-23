<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a teacher writes about a student. The student and parents can read it.
 *
 * @property int $id
 * @property int $student_id
 * @property int|null $teacher_id
 * @property string $category one of CATEGORIES; older remarks may hold free text
 * @property string $body
 * @property CarbonImmutable $date
 * @property-read Student|null $student
 * @property-read User|null $teacher
 */
class StudentRemark extends TenantOwnedModel
{
    public const CATEGORIES = ['praise', 'progress', 'behaviour', 'attention', 'other'];

    protected $fillable = ['student_id', 'teacher_id', 'category', 'body', 'date'];

    protected function casts(): array
    {
        return ['date' => 'immutable_date'];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<User, $this> */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }
}

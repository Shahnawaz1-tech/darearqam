<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One paper of an exam.
 *
 * @property int $id
 * @property int $exam_id
 * @property int|null $subject_id
 * @property list<int>|null $section_ids Who wrote it, kept when the results are published. Null: the whole class.
 * @property string $subject
 * @property Carbon|null $date
 * @property string|null $time
 * @property string|null $ends_at
 * @property string|null $hall
 * @property int|null $supervisor_id Who watches over the paper.
 * @property int $total_marks
 * @property int|null $passing_marks
 * @property-read User|null $supervisor
 */
class ExamSubject extends TenantOwnedModel
{
    protected $fillable = ['exam_id', 'subject_id', 'section_ids', 'subject', 'date', 'time', 'ends_at', 'hall', 'supervisor_id', 'total_marks', 'passing_marks'];

    protected function casts(): array
    {
        return ['date' => 'date', 'total_marks' => 'integer', 'passing_marks' => 'integer', 'subject_id' => 'integer', 'section_ids' => 'array', 'supervisor_id' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supervisor_id');
    }
}

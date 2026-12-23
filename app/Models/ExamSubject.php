<?php

namespace App\Models;

use Illuminate\Support\Carbon;

/**
 * One paper of an exam.
 *
 * @property int $id
 * @property int $exam_id
 * @property int|null $subject_id
 * @property string $subject
 * @property Carbon|null $date
 * @property string|null $time
 * @property string|null $hall
 * @property int $total_marks
 * @property int|null $passing_marks
 */
class ExamSubject extends TenantOwnedModel
{
    protected $fillable = ['exam_id', 'subject_id', 'subject', 'date', 'time', 'hall', 'total_marks', 'passing_marks'];

    protected function casts(): array
    {
        return ['date' => 'date', 'total_marks' => 'integer', 'passing_marks' => 'integer', 'subject_id' => 'integer'];
    }
}

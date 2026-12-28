<?php

namespace App\Models;

use Illuminate\Support\Carbon;

/**
 * One student's mark as it was when a teacher submitted the paper. It is only
 * ever added, so every attempt stays on record.
 *
 * @property int $id
 * @property int $exam_id
 * @property int $subject_id
 * @property int $student_id
 * @property int $attempt
 * @property int $marks_obtained
 * @property bool $is_absent
 * @property int|null $user_id
 * @property Carbon|null $reopened_at The office opened the paper again, so this one no longer counts towards the limit.
 * @property int|null $reopened_by
 * @property Carbon|null $created_at
 */
class ExamMarkAttempt extends TenantOwnedModel
{
    protected $fillable = ['exam_id', 'subject_id', 'student_id', 'attempt', 'marks_obtained', 'is_absent', 'user_id', 'reopened_at', 'reopened_by'];

    protected function casts(): array
    {
        return [
            'exam_id' => 'integer', 'subject_id' => 'integer', 'student_id' => 'integer', 'attempt' => 'integer',
            'marks_obtained' => 'integer', 'is_absent' => 'boolean', 'user_id' => 'integer', 'reopened_at' => 'datetime',
        ];
    }
}

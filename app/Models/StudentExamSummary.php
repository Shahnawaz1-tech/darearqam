<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property list<int>|null $missing_subjects Subjects without a mark, when it was published before it was complete. */
class StudentExamSummary extends TenantOwnedModel
{
    protected $fillable = [
        'exam_id', 'student_id', 'total_marks', 'obtained_marks',
        'percentage', 'grade', 'passed', 'position', 'missing_subjects',
    ];

    protected $hidden = ['grade_label'];

    /**
     * Grade names chosen by a madrasa can be longer than the original column,
     * so the full name is kept beside it.
     *
     * @return Attribute<string|null, string|null>
     */
    protected function grade(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value, array $attributes): ?string => $attributes['grade_label'] ?? $value,
            set: fn (?string $value): array => [
                'grade' => $value === null ? null : mb_substr($value, 0, 10),
                'grade_label' => $value,
            ],
        );
    }

    protected function casts(): array
    {
        return [
            'percentage' => 'decimal:2',
            'passed' => 'boolean',
            'missing_subjects' => 'array',
        ];
    }

    /** @return BelongsTo<Exam, $this> */
    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}

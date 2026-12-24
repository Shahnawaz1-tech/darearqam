<?php

namespace App\Models;

use App\Support\Wifaq;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One student on one Wifaq exam: a darja in a Hijri year.
 *
 * @property int $id
 * @property int $student_id
 * @property int $year
 * @property string $level
 * @property string|null $roll_number
 * @property string|null $outcome
 * @property int|null $marks_obtained
 * @property int|null $marks_total
 * @property string|null $grade
 * @property Carbon|null $published_at
 */
class WifaqEntry extends TenantOwnedModel
{
    protected $fillable = [
        'student_id', 'year', 'level', 'roll_number', 'outcome',
        'marks_obtained', 'marks_total', 'grade', 'published_at', 'added_by_name',
    ];

    protected function casts(): array
    {
        return [
            'student_id' => 'integer',
            'year' => 'integer',
            'marks_obtained' => 'integer',
            'marks_total' => 'integer',
            'published_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * The results a student and their parents may see, newest first.
     *
     * @return list<array{id: int, year: int, level: string, rollNumber: string|null, outcome: string, passed: bool, obtained: int|null, total: int|null, grade: string|null}>
     */
    public static function publishedFor(int $studentId): array
    {
        return array_values(self::query()
            ->where('student_id', $studentId)
            ->whereNotNull('published_at')
            ->whereNotNull('outcome')
            ->orderByDesc('year')
            ->orderByDesc('id')
            ->get()
            ->map(fn (self $entry): array => [
                'id' => $entry->id,
                'year' => $entry->year,
                'level' => Wifaq::levelName($entry->level),
                'rollNumber' => $entry->roll_number,
                'outcome' => Wifaq::outcomeName($entry->outcome),
                'passed' => $entry->outcome === 'passed',
                'obtained' => $entry->marks_obtained,
                'total' => $entry->marks_total,
                'grade' => $entry->grade,
            ])
            ->all());
    }
}

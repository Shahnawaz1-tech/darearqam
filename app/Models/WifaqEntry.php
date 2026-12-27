<?php

namespace App\Models;

use App\Support\Wifaq;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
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
 * @property-read Collection<int, WifaqMark> $marks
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

    /** @return HasMany<WifaqMark, $this> */
    public function marks(): HasMany
    {
        return $this->hasMany(WifaqMark::class);
    }

    public function percentage(): ?float
    {
        return $this->marks_obtained === null || ! $this->marks_total ? null : round($this->marks_obtained / $this->marks_total * 100, 1);
    }

    /**
     * The marks by subject, in the order of the darja. Empty where Wifaq's
     * result was recorded with its totals alone.
     *
     * @return list<array{name: string, total: int, marks: int|null, absent: bool}>
     */
    public function subjects(): array
    {
        return array_values($this->marks->loadMissing('paper')->filter(fn (WifaqMark $mark): bool => $mark->paper !== null)
            ->sortBy([['paper.position', 'asc'], ['paper.id', 'asc']])
            ->map(fn (WifaqMark $mark): array => [
                'name' => (string) $mark->paper?->name,
                'total' => (int) $mark->paper?->total_marks,
                'marks' => $mark->marks_obtained,
                'absent' => $mark->is_absent,
            ])->all());
    }

    /**
     * The results a student and their parents may see, newest first.
     *
     * @return list<array{id: int, year: int, level: string, rollNumber: string|null, registration: string|null, outcome: string, status: string, passed: bool, obtained: int|null, total: int|null, percentage: float|null, grade: string|null, subjects: list<array{name: string, total: int, marks: int|null, absent: bool}>}>
     */
    public static function publishedFor(int $studentId): array
    {
        return array_values(self::query()
            ->where('student_id', $studentId)
            ->whereNotNull('published_at')
            ->whereNotNull('outcome')
            ->with(['marks.paper', 'student'])
            ->orderByDesc('year')
            ->orderByDesc('id')
            ->get()
            ->map(fn (self $entry): array => [
                'id' => $entry->id,
                'year' => $entry->year,
                'level' => Wifaq::levelName($entry->level),
                'rollNumber' => $entry->roll_number,
                'registration' => $entry->student?->wifaq_registration_number,
                'outcome' => Wifaq::outcomeName($entry->outcome),
                'status' => (string) $entry->outcome,
                'passed' => $entry->outcome === 'passed',
                'obtained' => $entry->marks_obtained,
                'total' => $entry->marks_total,
                'percentage' => $entry->percentage(),
                'grade' => $entry->grade,
                'subjects' => $entry->subjects(),
            ])
            ->all());
    }
}

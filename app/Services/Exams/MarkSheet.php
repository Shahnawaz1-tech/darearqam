<?php

namespace App\Services\Exams;

use App\Models\Exam;
use App\Services\ExamResultService;
use Illuminate\Support\Collection;

/**
 * The marks of one exam as one person may see and change them: whose subject it
 * is, how often it was submitted and whether it is still open. It only answers
 * questions; MarksEntry and Rechecks write.
 *
 * @phpstan-import-type Paper from ExamResultService
 *
 * @phpstan-type Value array{marks: int, absent: bool}
 * @phpstan-type Attempts array{used: int, last: int, marks: int, absent: bool}
 * @phpstan-type State array{subject_id: int, status: string, students: int, entered: int, sent: int, locked: int, changed: int, open: int, mine: bool}
 */
final class MarkSheet
{
    /** How often a teacher may submit the marks of a student in one paper. */
    public const ATTEMPTS = 2;

    /** @var array<int, Paper> */
    private readonly array $bySubject;

    /**
     * @param  Collection<int, Paper>  $papers
     * @param  array<int, int|null>  $sections  Each student with their section, null outside the class of the exam.
     * @param  array<int, array<int, Value>>  $marks  By student and subject.
     * @param  array<int, array<int, Attempts>>  $attempts  By student and subject.
     * @param  array<int, array<int, list<int>>>  $teachers  By subject and section, 0 for none.
     * @param  int|null  $teacherId  The person, when a teacher. Null: the office, which is not held to anything here.
     * @param  \Closure(int|null, int): bool  $covers  Whether the teacher has lessons in this section and subject.
     */
    public function __construct(
        public readonly Exam $exam,
        public readonly Collection $papers,
        private readonly array $sections,
        private readonly array $marks,
        private readonly array $attempts,
        private readonly array $teachers,
        private readonly ?int $teacherId,
        private readonly \Closure $covers,
        private readonly bool $isLate,
    ) {
        $this->bySubject = $papers->keyBy('subject_id')->all();
    }

    public function isOffice(): bool
    {
        return $this->teacherId === null;
    }

    public function has(int $studentId): bool
    {
        return array_key_exists($studentId, $this->sections);
    }

    /** Whether the student writes this paper. A mark that is there counts, even if the section no longer learns it. */
    public function writes(int $subjectId, int $studentId): bool
    {
        $paper = $this->bySubject[$subjectId] ?? null;

        return $paper !== null && $this->has($studentId) && (isset($this->marks[$studentId][$subjectId])
            || $paper['sections'] === null || in_array($this->sections[$studentId], $paper['sections'], true));
    }

    /**
     * Who enters the marks of this student in this subject.
     *
     * @return list<int>
     */
    public function teachersOf(int $subjectId, int $studentId): array
    {
        return $this->teachers[$subjectId][$this->sections[$studentId] ?? 0] ?? [];
    }

    /** Is it this person's work to enter this mark? The office may do so for everybody. */
    public function mine(int $subjectId, int $studentId): bool
    {
        if ($this->teacherId === null) {
            return $this->has($studentId);
        }
        $teachers = $this->teachersOf($subjectId, $studentId);

        // With nobody to name at all, whoever has the class enters the marks.
        return $this->has($studentId) && ($teachers === []
            ? ($this->covers)($this->sections[$studentId], $subjectId)
            : in_array($this->teacherId, $teachers, true));
    }

    /** Before the results are out, a teacher sees the marks of their own lessons only. */
    public function sees(int $subjectId, int $studentId): bool
    {
        return $this->teacherId === null || $this->exam->is_published || $this->mine($subjectId, $studentId)
            || ($this->covers)($this->sections[$studentId] ?? null, $subjectId);
    }

    /** @return Value|null */
    public function mark(int $subjectId, int $studentId): ?array
    {
        return $this->marks[$studentId][$subjectId] ?? null;
    }

    /** How many of the allowed attempts are used up. */
    public function used(int $subjectId, int $studentId): int
    {
        return $this->attempts[$studentId][$subjectId]['used'] ?? 0;
    }

    /** The number of the last attempt, 0 before the first. */
    public function last(int $subjectId, int $studentId): int
    {
        return $this->attempts[$studentId][$subjectId]['last'] ?? 0;
    }

    public function isLocked(int $subjectId, int $studentId): bool
    {
        return $this->used($subjectId, $studentId) >= self::ATTEMPTS;
    }

    /** Whether the mark is no longer what was last submitted. */
    public function changed(int $subjectId, int $studentId): bool
    {
        $sent = $this->attempts[$studentId][$subjectId] ?? null;

        return $sent !== null && $this->mark($subjectId, $studentId) !== ['marks' => $sent['marks'], 'absent' => $sent['absent']];
    }

    /** Why teachers cannot enter any mark of this exam. Null: they can. */
    public function closed(): ?string
    {
        return match (true) {
            $this->exam->cancelled_at !== null => 'cancelled',
            (bool) $this->exam->is_published => 'published',
            $this->isLate => 'late',
            default => null,
        };
    }

    /** May this person change this mark right now? */
    public function open(int $subjectId, int $studentId): bool
    {
        return $this->teacherId === null
            ? $this->exam->cancelled_at === null && $this->has($studentId)
            : $this->closed() === null && $this->mine($subjectId, $studentId) && ! $this->isLocked($subjectId, $studentId);
    }

    /**
     * The students who write a paper, or those of them who are this person's.
     *
     * @return list<int>
     */
    public function writers(int $subjectId, bool $onlyMine = false): array
    {
        return array_values(array_filter(array_keys($this->sections),
            fn (int $studentId): bool => $this->writes($subjectId, $studentId) && (! $onlyMine || $this->mine($subjectId, $studentId))));
    }

    /**
     * How far the marks of one paper are. A teacher gets this for their own
     * students, and for a colleague's paper for all the students they see.
     *
     * @return State
     */
    public function state(int $subjectId): array
    {
        $students = $this->writers($subjectId, true);
        $mine = $students !== [];
        $students = $mine ? $students : $this->writers($subjectId);
        $count = fn (\Closure $test): int => count(array_filter($students, $test));
        $total = count($students);
        $entered = $count(fn (int $id): bool => $this->mark($subjectId, $id) !== null);
        $sent = $count(fn (int $id): bool => $this->last($subjectId, $id) > 0);
        $locked = $count(fn (int $id): bool => $this->isLocked($subjectId, $id));
        $changed = $count(fn (int $id): bool => ! $this->isLocked($subjectId, $id) && $this->changed($subjectId, $id));

        return [
            'subject_id' => $subjectId,
            'status' => match (true) {
                $total === 0 => 'none',
                (bool) $this->exam->is_published => 'published',
                $locked === $total => 'locked',
                $changed > 0 => 'changed',
                $sent === $total => 'submitted',
                $entered === 0 => 'pending',
                $entered === $total && $sent === 0 => 'draft',
                default => 'progress',
            },
            'students' => $total,
            'entered' => $entered,
            'sent' => $sent,
            'locked' => $locked,
            'changed' => $changed,
            'open' => $count(fn (int $id): bool => $this->open($subjectId, $id)),
            'mine' => $mine,
        ];
    }

    /**
     * The papers this person may see: all of them for the office and after
     * publishing, else those where they teach.
     *
     * @return Collection<int, Paper>
     */
    public function visiblePapers(): Collection
    {
        if ($this->teacherId === null || $this->exam->is_published) {
            return $this->papers;
        }

        return $this->papers->filter(function (array $paper): bool {
            foreach (array_keys($this->sections) as $studentId) {
                if ($this->writes($paper['subject_id'], $studentId) && $this->sees($paper['subject_id'], $studentId)) {
                    return true;
                }
            }

            // A class without students yet still shows the teacher their paper.
            return $this->sections === [] && ($this->covers)(null, $paper['subject_id']);
        })->values();
    }
}

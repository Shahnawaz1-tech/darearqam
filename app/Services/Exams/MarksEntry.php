<?php

namespace App\Services\Exams;

use App\Models\Exam;
use App\Models\ExamMarkAttempt;
use App\Models\ExamRecheck;
use App\Models\Result;
use App\Models\User;
use App\Services\ExamResultService;
use App\Support\ResultRules;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The one place where exam marks are written. A teacher enters the marks of the
 * own subject and submits them, twice at most; then they are locked. The office
 * may enter and correct every mark. Each change is recorded.
 *
 * Every step holds the row of the exam, so two people never count attempts, or
 * publish, over each other.
 *
 * @phpstan-import-type Paper from ExamResultService
 * @phpstan-import-type Value from MarkSheet
 *
 * @phpstan-type Mark array{student_id: int, subject_id: int, marks: int|null, absent: bool}
 */
class MarksEntry
{
    public function __construct(
        private readonly ExamResultService $results,
        private readonly MarkSheets $sheets,
    ) {}

    /**
     * Save marks. An empty, not-absent entry clears a mark that is not published.
     *
     * @param  list<Mark>  $marks
     */
    public function save(Exam $exam, array $marks, User $user, ?string $reason = null): int
    {
        return DB::transaction(function () use ($exam, $marks, $user, $reason): int {
            $exam = $this->results->lock($exam);
            $this->results->refuseCancelled($exam);
            $papers = $this->results->savePapers($exam)->keyBy('subject_id');
            $sheet = $this->sheets->open($exam, $user);
            if (! $sheet->isOffice()) {
                $this->refuseClosed($sheet);
            }
            $reason = trim((string) $reason);
            $changed = 0;

            foreach ($marks as $mark) {
                ['subject_id' => $subjectId, 'student_id' => $studentId] = $mark;
                $paper = $papers->get($subjectId);
                if ($paper === null) {
                    throw ValidationException::withMessages(['marks' => __('This subject is not part of the exam.')]);
                }
                if (! $sheet->has($studentId)) {
                    throw new AuthorizationException(__('You cannot enter marks for this student.'));
                }
                if (! $sheet->mine($subjectId, $studentId)) {
                    throw new AuthorizationException(__(':subject is taught by another teacher. You can only enter marks for your own subjects.', ['subject' => $paper['name']]));
                }

                $new = $this->value($paper, $mark['marks'], $mark['absent']);
                $old = $sheet->mark($subjectId, $studentId);
                if ($old === $new) {
                    continue;
                }
                if (! $sheet->isOffice() && $sheet->isLocked($subjectId, $studentId)) {
                    throw ValidationException::withMessages(['marks' => __('The marks of :subject are locked after :count attempts. Ask for a recheck to correct one.', ['subject' => $paper['name'], 'count' => MarkSheet::ATTEMPTS])]);
                }
                if ($new === null && $exam->is_published) {
                    throw ValidationException::withMessages(['marks' => __('A published mark cannot be left empty.')]);
                }
                // What a teacher has submitted or students have seen is not changed without saying why.
                if (mb_strlen($reason) < 5 && ($exam->is_published || ($sheet->isOffice() && $old !== null && $sheet->last($subjectId, $studentId) > 0))) {
                    throw ValidationException::withMessages(['reason' => $exam->is_published
                        ? __('Give a reason for changing published results.')
                        : __('Give a reason for changing marks a teacher has submitted.')]);
                }
                if ($old === null && ! $sheet->writes($subjectId, $studentId)) {
                    throw ValidationException::withMessages(['marks' => __(':subject is not taught in the section of this student.', ['subject' => $paper['name']])]);
                }

                $this->put($exam, $paper, $studentId, $old, $new, $user, $reason === '' ? null : $reason);
                if ($sheet->isOffice()) {
                    $this->settle($exam, $subjectId, $studentId, $new, $user);
                }
                $changed++;
            }

            if ($changed > 0 && $exam->is_published) {
                $this->results->recalculate($exam);
            }

            return $changed;
        });
    }

    /**
     * A teacher hands in a paper: the first attempt, or the second and last.
     * Everybody has to have a mark. The paper goes in as a whole; only where new
     * students get their first attempt do the others keep theirs, unless changed.
     *
     * @return array{students: int, locked: bool} Whether nothing of it is open any more.
     */
    public function submit(Exam $exam, int $subjectId, User $user): array
    {
        return DB::transaction(function () use ($exam, $subjectId, $user): array {
            $exam = $this->results->lock($exam);
            $this->results->savePapers($exam);
            $sheet = $this->sheets->open($exam, $user);
            $this->refuseClosed($sheet);
            $mine = $sheet->writers($subjectId, true);
            if ($sheet->isOffice() || $mine === []) {
                throw new AuthorizationException(__('Only the teacher of this subject can submit its marks.'));
            }

            $open = array_values(array_filter($mine, fn (int $id): bool => $sheet->open($subjectId, $id)));
            if ($open === []) {
                throw ValidationException::withMessages(['submit' => __('These marks are already submitted and locked.')]);
            }
            $missing = count(array_filter($open, fn (int $id): bool => $sheet->mark($subjectId, $id) === null));
            if ($missing > 0) {
                throw ValidationException::withMessages(['submit' => __(':count students have no mark yet. Enter it or mark the student absent.', ['count' => $missing])]);
            }

            $first = array_filter($open, fn (int $id): bool => $sheet->last($subjectId, $id) === 0);
            $going = $first === [] ? $open : array_filter($open, fn (int $id): bool => $sheet->last($subjectId, $id) === 0 || $sheet->changed($subjectId, $id));
            $number = 1;
            foreach ($going as $studentId) {
                /** @var Value $mark */
                $mark = $sheet->mark($subjectId, $studentId);
                $attempt = $sheet->last($subjectId, $studentId) + 1;
                $number = max($number, $attempt);
                ExamMarkAttempt::query()->create([
                    'exam_id' => $exam->id, 'subject_id' => $subjectId, 'student_id' => $studentId, 'attempt' => $attempt,
                    'marks_obtained' => $mark['marks'], 'is_absent' => $mark['absent'], 'user_id' => $user->id,
                ]);
            }
            $this->results->audit($exam, 'marks_submitted', null, ['attempt' => $number, 'students' => count($going)], null, $user, null, $subjectId);

            $sheet = $this->sheets->open($exam, $user);

            return ['students' => count($going), 'locked' => $sheet->state($subjectId)['open'] === 0];
        });
    }

    /** The office gives the teachers of a locked paper one more attempt. Returns for how many students. */
    public function reopen(Exam $exam, int $subjectId, User $user, string $reason): int
    {
        return DB::transaction(function () use ($exam, $subjectId, $user, $reason): int {
            $exam = $this->results->lock($exam);
            $this->results->refuseCancelled($exam);
            $sheet = $this->sheets->open($exam, $user);
            if (! $sheet->isOffice()) {
                throw new AuthorizationException;
            }
            $closed = $sheet->closed();
            if ($closed !== null) {
                throw ValidationException::withMessages(['reason' => $closed === 'published'
                    ? __('Unpublish the results before opening marks entry again.')
                    : __('The last day for marks has passed. Move it first, then open the paper again.')]);
            }
            $locked = array_filter($sheet->writers($subjectId), fn (int $id): bool => $sheet->isLocked($subjectId, $id));
            if ($locked === []) {
                throw ValidationException::withMessages(['reason' => __('This paper is not locked.')]);
            }

            foreach ($locked as $studentId) {
                ExamMarkAttempt::query()->where(['exam_id' => $exam->id, 'subject_id' => $subjectId, 'student_id' => $studentId, 'attempt' => $sheet->last($subjectId, $studentId)])
                    ->update(['reopened_at' => now(), 'reopened_by' => $user->id]);
            }
            $this->results->audit($exam, 'marks_reopened', null, ['students' => count($locked)], $reason, $user, null, $subjectId);

            return count($locked);
        });
    }

    /**
     * Write one mark and what it was before. Only inside a transaction that
     * holds the exam, after everything else has been checked.
     *
     * @param  Paper  $paper
     * @param  Value|null  $old
     * @param  Value|null  $new
     */
    public function put(Exam $exam, array $paper, int $studentId, ?array $old, ?array $new, User $user, ?string $reason, ?string $action = null): void
    {
        $where = ['exam_id' => $exam->id, 'student_id' => $studentId, 'subject_id' => $paper['subject_id']];
        $stored = fn (?array $value): ?array => $value === null ? null : ['marks_obtained' => $value['marks'], 'is_absent' => $value['absent']];

        if ($new === null) {
            Result::query()->where($where)->delete();
        } else {
            $grade = $new['absent'] ? null : ResultRules::grade($this->results->percentage($new['marks'], $paper['total_marks']), $this->results->rules($exam));
            $result = Result::query()->where($where)->lockForUpdate()->first() ?? new Result($where);
            $result->fill([
                ...(array) $stored($new),
                // The older column accepts only the original letter grades.
                'grade' => $new['absent'] ? 'absent' : (in_array($grade, ['A+', 'A', 'B', 'C', 'D', 'F'], true) ? $grade : null),
            ])->save();
        }

        $this->results->audit($exam, $action ?? match (true) {
            (bool) $exam->is_published => 'post_publish_edit',
            $old === null => 'mark_entered',
            $new === null => 'mark_removed',
            default => 'mark_changed',
        }, $stored($old), $stored($new), $reason, $user, $studentId, $paper['subject_id']);
    }

    /**
     * What was typed, checked against the paper. Null: left empty.
     *
     * @param  Paper  $paper
     * @return Value|null
     */
    public function value(array $paper, ?int $marks, bool $absent): ?array
    {
        $marks = $absent ? 0 : $marks;
        if ($marks !== null && ($marks < 0 || $marks > $paper['total_marks'])) {
            throw ValidationException::withMessages(['marks' => __(':subject: marks must be between 0 and :total.', ['subject' => $paper['name'], 'total' => $paper['total_marks']])]);
        }

        return $marks === null ? null : ['marks' => $marks, 'absent' => $absent];
    }

    /**
     * The office corrected a mark itself, so a request about it is answered.
     *
     * @param  Value|null  $new
     */
    private function settle(Exam $exam, int $subjectId, int $studentId, ?array $new, User $user): void
    {
        if ($new === null) {
            return;
        }
        foreach (ExamRecheck::query()->where(['exam_id' => $exam->id, 'subject_id' => $subjectId, 'student_id' => $studentId, 'is_open' => 1])->lockForUpdate()->get() as $recheck) {
            $recheck->update([
                'status' => 'corrected', 'is_open' => null,
                'decided_by' => $recheck->decided_by ?? $user->id, 'decided_at' => $recheck->decided_at ?? now(),
                'corrected_marks' => $new['absent'] ? null : $new['marks'], 'corrected_absent' => $new['absent'], 'corrected_by' => $user->id, 'corrected_at' => now(),
            ]);
        }
    }

    private function refuseClosed(MarkSheet $sheet): void
    {
        $why = match ($sheet->closed()) {
            null => null,
            'cancelled' => __('This exam is cancelled.'),
            'published' => __('Published results are locked. Ask for a recheck to correct a mark.'),
            default => __('The last day for marks was :date. Ask the office, or ask for a recheck to correct a mark.', ['date' => (string) $sheet->exam->marks_due_on?->toDateString()]),
        };
        if ($why !== null) {
            throw ValidationException::withMessages(['exam' => $why]);
        }
    }
}

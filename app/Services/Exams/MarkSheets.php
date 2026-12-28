<?php

namespace App\Services\Exams;

use App\Models\Exam;
use App\Models\ExamMarkAttempt;
use App\Models\MadrasaClass;
use App\Models\Result;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use App\Services\Academics\SubjectTeachers;
use App\Services\ExamResultService;
use App\Support\StudentAccess;
use App\Support\TeacherScope;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Reads the marks of exams for one person. Any number of exams takes the same
 * few queries, so a list of exams can say how far each paper is.
 *
 * @phpstan-import-type Paper from ExamResultService
 * @phpstan-import-type Value from MarkSheet
 * @phpstan-import-type Attempts from MarkSheet
 */
class MarkSheets
{
    public function __construct(
        private readonly ExamResultService $results,
        private readonly SubjectTeachers $subjectTeachers,
        private readonly TeacherScope $teaching,
        private readonly StudentAccess $access,
        private readonly TenantContext $context,
    ) {}

    public function open(Exam $exam, User $user): MarkSheet
    {
        return $this->all(collect([$exam]), $user)[$exam->id];
    }

    /**
     * @param  Collection<int, Exam>  $exams
     * @return array<int, MarkSheet>
     */
    public function all(Collection $exams, User $user): array
    {
        if ($exams->isEmpty()) {
            return [];
        }
        $ids = $exams->pluck('id')->all();
        $papers = $this->results->papersOfMany($exams);
        $marks = $this->marks($ids);
        $attempts = $this->attempts($ids);
        $classes = MadrasaClass::query()->with('sections')->whereIn('id', $exams->pluck('class_id'))->get()->keyBy('id');
        $students = $this->access->scope(Student::query(), $user)
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $now) => $now->whereIn('students.class_id', $classes->keys())->where('students.status', 'active'))
                ->orWhereIn('students.id', Result::query()->whereIn('exam_id', $ids)->select('student_id')))
            ->get(['students.id', 'students.class_id', 'students.section_id', 'students.status']);

        $rosters = [];
        foreach ($exams as $exam) {
            $limit = $exam->sectionIds();
            $rosters[$exam->id] = [];
            foreach ($students as $student) {
                $inClass = (int) $student->class_id === (int) $exam->class_id;
                $sectionId = $student->section_id === null ? null : (int) $student->section_id;
                if (isset($marks[$exam->id][$student->id])
                    || ($inClass && $student->status === 'active' && ($limit === null || in_array($sectionId, $limit, true)))) {
                    $rosters[$exam->id][(int) $student->id] = $inClass ? $sectionId : null;
                }
            }
        }

        $teachers = $this->teachers($exams, $papers, $rosters, $classes);
        $lessons = $this->teaching->lessons($user);
        $today = $this->context->today()->toDateString();
        $sheets = [];
        foreach ($exams as $exam) {
            $covers = fn (?int $sectionId, int $subjectId): bool => $lessons->contains(fn (array $lesson): bool => $lesson['class'] === (int) $exam->class_id
                && ($sectionId === null || $lesson['section'] === null || $lesson['section'] === $sectionId)
                && ($lesson['subject'] === null || $lesson['subject'] === $subjectId));
            $sheets[(int) $exam->id] = new MarkSheet(
                $exam, $papers[$exam->id], $rosters[$exam->id], $marks[$exam->id] ?? [], $attempts[$exam->id] ?? [], $teachers[$exam->id] ?? [],
                Gate::forUser($user)->allows('update', $exam) ? null : (int) $user->id, $covers,
                $exam->marks_due_on !== null && $exam->marks_due_on->toDateString() < $today,
            );
        }

        return $sheets;
    }

    /**
     * @param  array<int, int>  $examIds
     * @return array<int, array<int, array<int, Value>>> By exam, student and subject.
     */
    private function marks(array $examIds): array
    {
        $marks = [];
        foreach (Result::query()->whereIn('exam_id', $examIds)->toBase()->get(['exam_id', 'student_id', 'subject_id', 'marks_obtained', 'is_absent']) as $row) {
            $marks[(int) $row->exam_id][(int) $row->student_id][(int) $row->subject_id] = ['marks' => (int) $row->marks_obtained, 'absent' => (bool) $row->is_absent];
        }

        return $marks;
    }

    /**
     * @param  array<int, int>  $examIds
     * @return array<int, array<int, array<int, Attempts>>> By exam, student and subject.
     */
    private function attempts(array $examIds): array
    {
        $attempts = [];
        $rows = ExamMarkAttempt::query()->whereIn('exam_id', $examIds)->orderBy('attempt')->toBase()
            ->get(['exam_id', 'student_id', 'subject_id', 'attempt', 'marks_obtained', 'is_absent', 'reopened_at']);
        foreach ($rows as $row) {
            $before = $attempts[(int) $row->exam_id][(int) $row->student_id][(int) $row->subject_id] ?? null;
            $attempts[(int) $row->exam_id][(int) $row->student_id][(int) $row->subject_id] = [
                'used' => ($before['used'] ?? 0) + ($row->reopened_at === null ? 1 : 0),
                'last' => (int) $row->attempt,
                'marks' => (int) $row->marks_obtained,
                'absent' => (bool) $row->is_absent,
            ];
        }

        return $attempts;
    }

    /**
     * @param  Collection<int, Exam>  $exams
     * @param  array<int, Collection<int, Paper>>  $papers
     * @param  array<int, array<int, int|null>>  $rosters
     * @param  Collection<int, MadrasaClass>  $classes
     * @return array<int, array<int, array<int, list<int>>>> By exam, subject and section.
     */
    private function teachers(Collection $exams, array $papers, array $rosters, Collection $classes): array
    {
        $subjects = Subject::query()->whereIn('id', collect($papers)->flatMap(fn (Collection $own) => $own->pluck('subject_id'))->unique())->get()->keyBy('id');
        $places = [];
        foreach ($exams as $exam) {
            $class = $classes->get($exam->class_id);
            if ($class === null) {
                continue;
            }
            // 0 stands for students without a section, and tells who teaches the class as a whole.
            foreach (array_unique([0, ...array_map(intval(...), $rosters[$exam->id])]) as $sectionId) {
                foreach ($papers[$exam->id] as $paper) {
                    $subject = $subjects->get($paper['subject_id']);
                    if ($subject !== null) {
                        $places["{$exam->id}|{$paper['subject_id']}|{$sectionId}"] = [
                            'class' => $class, 'section' => $class->sections->firstWhere('id', $sectionId), 'subject' => $subject,
                        ];
                    }
                }
            }
        }

        $teachers = [];
        foreach ($this->subjectTeachers->of(collect($places)) as $key => $ids) {
            [$examId, $subjectId, $sectionId] = array_map(intval(...), explode('|', $key));
            $teachers[$examId][$subjectId][$sectionId] = $ids;
        }

        return $teachers;
    }
}

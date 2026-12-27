<?php

namespace App\Services\Exams;

use App\Models\Exam;
use App\Models\Result;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentExamSummary;
use App\Services\ExamResultService;
use App\Support\ResultRules;
use Illuminate\Support\Collection;

/**
 * The results of the madrasa's own exams as a student and their parents may see
 * them: published ones only, never of a cancelled exam. The student portal, the
 * parent page and the website all read them here. Callers authorise the student.
 *
 * @phpstan-import-type StudentRow from ExamResultService
 *
 * @phpstan-type SubjectResult array{name: string, marks: int|null, total: int, passing: int, absent: bool, grade: string|null, passed: bool}
 * @phpstan-type FamilyResult array{examId: int, exam: string, type: string, date: string|null, session: string|null, class: string|null, section: string|null, marks: int, total: int, percent: float|null, grade: string|null, position: int|null, status: 'pass'|'fail'|'incomplete'|null, card: bool, subjects: list<SubjectResult>}
 */
class PublishedResults
{
    public function __construct(private readonly ExamResultService $results) {}

    /**
     * The latest exam first.
     *
     * @return list<FamilyResult>
     */
    public function of(Student $student, int $limit = 60): array
    {
        $exams = Exam::query()->published()->notCancelled()
            // Results from an earlier class stay visible after promotion.
            ->whereIn('id', Result::query()->where('student_id', $student->id)->select('exam_id'))
            ->with(['class:id,name', 'academicSession:id,name'])
            ->orderByDesc('exam_date')->orderByDesc('id')->limit($limit)->get();
        $summaries = StudentExamSummary::query()->where('student_id', $student->id)->whereIn('exam_id', $exams->modelKeys())->get()->keyBy('exam_id');
        $sections = $this->sections($student, $exams->toBase());
        $rows = $this->results->rowsOfMany($exams->toBase(), $student);
        $shown = [];
        foreach ($exams as $exam) {
            $shown[] = $this->one($exam, $rows[(int) $exam->id], $summaries->get($exam->id), $sections[(int) $exam->class_id] ?? null);
        }

        return $shown;
    }

    /**
     * The section the student was in while in the class of each exam.
     *
     * @param  Collection<int, Exam>  $exams
     * @return array<int, string|null> by class id
     */
    public function sections(Student $student, Collection $exams): array
    {
        $earlier = $exams->pluck('class_id')->reject(fn ($id): bool => (int) $id === (int) $student->class_id)->unique();
        $names = $earlier->isEmpty() ? [] : StudentEnrollment::query()->with('section:id,name')
            ->where('student_id', $student->id)->whereIn('class_id', $earlier)->orderBy('started_at')->orderBy('id')->get()
            ->mapWithKeys(fn (StudentEnrollment $place): array => [(int) $place->class_id => $place->section?->name])->all();

        return $student->class_id === null ? $names : [(int) $student->class_id => $student->section?->name] + $names;
    }

    /**
     * @param  list<StudentRow>  $rows
     * @return FamilyResult
     */
    private function one(Exam $exam, array $rows, ?StudentExamSummary $summary, ?string $section): array
    {
        $marks = (int) ($summary === null ? array_sum(array_column($rows, 'obtained')) : $summary->getAttribute('obtained_marks'));
        $total = (int) ($summary === null ? array_sum(array_column($rows, 'total')) : $summary->getAttribute('total_marks'));
        $incomplete = ($summary->missing_subjects ?? []) !== [];
        $percent = $incomplete ? null : round($summary === null ? $this->results->percentage($marks, $total) : (float) $summary->getAttribute('percentage'), 1);

        return [
            'examId' => (int) $exam->id,
            'exam' => (string) $exam->title,
            'type' => (string) $exam->type,
            'date' => $exam->exam_date?->toDateString(),
            'session' => $exam->academicSession->name ?? $exam->academic_year ?? $exam->session,
            'class' => $exam->class?->name,
            'section' => $section,
            'marks' => $marks,
            'total' => $total,
            // Without every mark there is no percentage, grade or position yet.
            'percent' => $percent,
            'grade' => match (true) {
                $percent === null => null,
                $summary === null => ResultRules::grade($percent, $this->results->rules($exam)),
                default => $summary->grade,
            },
            'position' => $summary?->getAttribute('position') === null ? null : (int) $summary->getAttribute('position'),
            // Published before totals were stored: the marks alone are certain.
            'status' => match (true) {
                $summary === null => null,
                $incomplete => 'incomplete',
                default => $summary->getAttribute('passed') ? 'pass' : 'fail',
            },
            'card' => $summary !== null,
            'subjects' => array_map(fn (array $row): array => [
                'name' => $row['subject'],
                'marks' => $row['obtained'],
                'total' => $row['total'],
                'passing' => $row['passing'],
                'absent' => $row['absent'],
                'grade' => $row['absent'] ? null : $row['grade'],
                'passed' => $row['passed'],
            ], $rows),
        ];
    }
}

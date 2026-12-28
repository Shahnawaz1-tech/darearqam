<?php

namespace App\Services;

use App\Models\Exam;
use App\Models\Result;
use App\Models\Student;
use App\Models\StudentExamSummary;
use App\Models\Tenant;
use App\Services\Attendance\SessionClock;
use App\Services\Exams\PublishedResults;
use App\Tenancy\TenantContext;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;

/**
 * Printable pages for exams. The browser prints them, so Urdu names and
 * right-to-left text come out as they appear on screen. Callers authorise.
 *
 * @phpstan-import-type Paper from ExamResultService
 * @phpstan-import-type Standing from ExamResultService
 */
class ResultCardPrinter
{
    public function __construct(
        private readonly ExamResultService $results,
        private readonly TenantContext $tenantContext,
        private readonly SessionClock $clock,
        private readonly PublishedResults $published,
    ) {}

    /** @param iterable<Student> $students */
    public function cards(Exam $exam, iterable $students): Response
    {
        $rules = $this->results->rules($exam);
        $cards = [];
        foreach ($students as $student) {
            $student->loadMissing(['section:id,name', 'user:id,avatar_path']);
            $cards[] = ['student' => $student, 'section' => $this->published->sections($student, collect([$exam]))[(int) $exam->class_id] ?? null, ...$this->results->card($exam, $student)];
        }

        return $this->page('documents.result-card', $exam, [
            'cards' => $cards,
            'rules' => $rules,
            // Positions given inside a section are not out of the whole class.
            'among' => $rules['position_basis'] === 'class'
                ? StudentExamSummary::query()->where('exam_id', $exam->id)->whereNotNull('position')->count()
                : null,
        ]);
    }

    public function dateSheet(Exam $exam): Response
    {
        return $this->page('documents.date-sheet', $exam, ['papers' => $this->results->papers($exam)]);
    }

    /**
     * Every student and every subject of the class on one sheet.
     *
     * @param  Collection<int, Standing>  $standings
     */
    public function resultSheet(Exam $exam, Collection $standings): Response
    {
        $ids = $standings->pluck('student_id');
        $students = Student::withTrashed()->whereIn('id', $ids)
            ->get(['id', 'name', 'father_name', 'roll_number', 'admission_number'])->keyBy('id');
        $marks = Result::query()->where('exam_id', $exam->id)->whereIn('student_id', $ids)->get()->groupBy('student_id');

        return $this->page('documents.result-sheet', $exam, [
            'papers' => $this->results->papers($exam),
            'analysis' => $this->results->analysis($exam, $standings),
            'rows' => $standings->filter(fn (array $row): bool => $students->has($row['student_id']))
                ->map(fn (array $row): array => [
                    ...$row,
                    'student' => $students[$row['student_id']],
                    'marks' => $marks->get($row['student_id'], collect())->keyBy('subject_id'),
                ])->values(),
        ]);
    }

    /**
     * Empty sheets to write marks on by hand, one for each paper.
     *
     * @param  Collection<int, Paper>  $papers
     * @param  Collection<int, Student>  $students
     */
    public function marksSheet(Exam $exam, Collection $papers, Collection $students): Response
    {
        return $this->page('documents.marks-sheet', $exam, [
            'papers' => $papers->map(fn (array $paper): array => [
                ...$paper, 'students' => $students->filter(fn (Student $student): bool => $this->results->learns($paper, $student->section_id))->values(),
            ]),
        ]);
    }

    /** @param array<string, mixed> $data */
    private function page(string $view, Exam $exam, array $data): Response
    {
        $tenant = $this->tenantContext->current();
        abort_unless($tenant instanceof Tenant, 403);

        return response()
            ->view($view, [
                ...$data,
                'exam' => $exam->loadMissing('class:id,name'),
                'tenant' => $tenant,
                'rtl' => in_array(app()->getLocale(), ['ur', 'ar'], true),
                'printedOn' => $this->clock->now()->settings(['locale' => app()->getLocale()])->translatedFormat('j F Y'),
            ])
            ->header('Cache-Control', 'private, no-store');
    }
}

<?php

namespace App\Services;

use App\Models\Exam;
use App\Models\ExamResultAudit;
use App\Models\ExamSubject;
use App\Models\Result;
use App\Models\Student;
use App\Models\StudentExamSummary;
use App\Models\Subject;
use App\Models\User;
use App\Support\ResultRules;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The one place where exam marks are saved, published and totalled.
 *
 * @phpstan-import-type Rules from ResultRules
 *
 * @phpstan-type Paper array{id: int|null, subject_id: int, name: string, total_marks: int, passing_marks: int, date: string|null, time: string|null, ends_at: string|null, hall: string|null, sections: list<int>|null}
 * @phpstan-type Mark array{student_id: int, subject_id: int, marks: int|null, absent: bool}
 * @phpstan-type Standing array{student_id: int, total_marks: int, obtained_marks: int, percentage: float, grade: string|null, passed: bool, position: int|null}
 * @phpstan-type SubjectAnalysis array{subject_id: int, name: string, total_marks: int, appeared: int, absent: int, passed: int, average: float|null, highest: int|null, lowest: int|null}
 * @phpstan-type Analysis array{students: int, passed: int, average: float|null, highest: float|null, grades: list<array{name: string, count: int}>, subjects: list<SubjectAnalysis>}
 * @phpstan-type Progress array{papers: int, students: int, entered: int, expected: int, complete: bool, firstDate: string|null, lastDate: string|null, results: int|null, passed: int|null}
 */
class ExamResultService
{
    public function __construct(
        private readonly StudentAccess $studentAccess,
        private readonly TenantContext $tenantContext,
    ) {}

    /**
     * The rules published with this exam, or the madrasa's current rules.
     *
     * @return Rules
     */
    public function rules(Exam $exam): array
    {
        return ResultRules::from($exam->result_rules ?? $this->tenantContext->current()?->result_settings);
    }

    /**
     * Active subjects of the exam's class, however they were linked to it.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Subject>
     */
    public function classSubjects(Exam $exam): \Illuminate\Database\Eloquent\Collection
    {
        return Subject::query()
            ->where(fn (Builder $query) => $query
                ->where('class_id', $exam->class_id)
                ->orWhereIn('id', DB::table('class_subject')
                    ->where('tenant_id', $exam->tenant_id)
                    ->where('class_id', $exam->class_id)
                    ->select('subject_id')))
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    /**
     * The exam's saved papers. An exam without any yet takes the class's
     * subjects; one already published keeps to the subjects that have marks.
     * "sections" tells which sections write a paper, null for the whole class: as
     * the subject is taught today, or as it was when the results were published.
     *
     * @return Collection<int, Paper>
     */
    public function papers(Exam $exam): Collection
    {
        $saved = ExamSubject::query()
            ->where('exam_id', $exam->id)
            ->whereNotNull('subject_id')
            ->orderByRaw('date is null')
            ->orderBy('date')
            ->orderBy('time')
            ->orderBy('subject')
            ->get();

        $limits = $exam->is_published ? [] : Subject::sectionsByClass([$exam->class_id])[$exam->class_id] ?? [];

        if ($saved->isNotEmpty()) {
            /** @var list<Paper> $rows */
            $rows = array_values(array_map(fn (ExamSubject $paper): array => [
                'id' => (int) $paper->id,
                'subject_id' => (int) $paper->subject_id,
                'name' => (string) $paper->subject,
                'total_marks' => (int) $paper->total_marks,
                'passing_marks' => (int) ($paper->passing_marks ?? 0),
                'date' => $paper->date?->toDateString(),
                'time' => $paper->time === null ? null : substr((string) $paper->time, 0, 5),
                'ends_at' => $paper->ends_at === null ? null : substr($paper->ends_at, 0, 5),
                'hall' => $paper->hall,
                'sections' => $exam->is_published ? $paper->section_ids : $limits[(int) $paper->subject_id] ?? null,
            ], $saved->all()));

            return collect($rows);
        }

        $marked = Result::query()->where('exam_id', $exam->id)->distinct()->pluck('subject_id')->map(fn ($id): int => (int) $id);
        $subjects = $exam->is_published && $marked->isNotEmpty()
            ? Subject::query()->whereIn('id', $marked)->orderBy('name')->get()
            : $this->classSubjects($exam)
                ->concat(Subject::query()->whereIn('id', $marked)->get())
                ->unique('id')
                ->values();

        /** @var list<Paper> $rows */
        $rows = array_values(array_map(fn (Subject $subject): array => [
            'id' => null,
            'subject_id' => (int) $subject->id,
            'name' => (string) $subject->name,
            'total_marks' => (int) $subject->total_marks,
            'passing_marks' => (int) $subject->passing_marks,
            'date' => null,
            'time' => null,
            'ends_at' => null,
            'hall' => null,
            'sections' => $limits[(int) $subject->id] ?? null,
        ], $subjects->all()));

        return collect($rows);
    }

    /**
     * Whether the section of a student learns the subject of this paper.
     *
     * @param  Paper  $paper
     */
    public function learns(array $paper, ?int $sectionId): bool
    {
        return $paper['sections'] === null || in_array($sectionId, $paper['sections'], true);
    }

    /**
     * The papers that count for one student. A paper of other sections does not,
     * unless a mark is there. Published results have every mark in, so there the
     * mark alone tells: the student may have changed the section since.
     *
     * @param  Collection<int, Paper>  $papers
     * @param  array<int, int>  $marked  Subject ids with a mark.
     * @return Collection<int, Paper>
     */
    private function papersOf(Exam $exam, Collection $papers, ?int $sectionId, array $marked): Collection
    {
        return $papers->filter(fn (array $paper): bool => in_array($paper['subject_id'], $marked, true)
            || $paper['sections'] === null
            || (! $exam->is_published && $this->learns($paper, $sectionId)))->values();
    }

    /**
     * Store the papers, so later changes to a subject do not alter this exam.
     *
     * @return Collection<int, Paper>
     */
    public function savePapers(Exam $exam): Collection
    {
        $papers = $this->papers($exam);

        foreach ($papers->whereNull('id') as $paper) {
            // Older date-sheet rows carry only a name; adopt a matching one.
            $row = ExamSubject::query()
                ->where('exam_id', $exam->id)
                ->whereNull('subject_id')
                ->where('subject', $paper['name'])
                ->first() ?? new ExamSubject(['exam_id' => $exam->id, 'subject' => $paper['name']]);

            $row->fill([
                'subject_id' => $paper['subject_id'],
                'total_marks' => $paper['total_marks'],
                'passing_marks' => $paper['passing_marks'],
            ])->save();
        }

        return $this->papers($exam);
    }

    /**
     * Students the exam is about: the class as it is now, plus anyone who
     * already has marks and has since moved.
     *
     * @return Builder<Student>
     */
    public function roster(Exam $exam): Builder
    {
        return Student::query()->where(fn (Builder $query) => $query
            ->where(fn (Builder $current) => $current
                ->where('students.class_id', $exam->class_id)
                ->where('students.status', 'active'))
            ->orWhereIn('students.id', Result::query()->where('exam_id', $exam->id)->select('student_id')));
    }

    /**
     * The roster limited to the students this user may see.
     *
     * @return Builder<Student>
     */
    public function rosterFor(Exam $exam, User $user): Builder
    {
        return $this->studentAccess->scope($this->roster($exam), $user);
    }

    /**
     * Save marks. An empty, not-absent entry clears a draft mark.
     *
     * @param  list<Mark>  $marks
     */
    public function saveMarks(Exam $exam, array $marks, User $user, ?string $reason = null): int
    {
        return DB::transaction(function () use ($exam, $marks, $user, $reason): int {
            $exam = $this->lock($exam);
            $this->refuseCancelled($exam);
            $reason = trim((string) $reason);

            if ($exam->is_published && mb_strlen($reason) < 5) {
                throw ValidationException::withMessages(['reason' => __('Give a reason for changing published results.')]);
            }

            $papers = $this->savePapers($exam)->keyBy('subject_id');
            $allowed = $this->rosterFor($exam, $user)
                ->whereIn('students.id', array_column($marks, 'student_id'))
                ->pluck('students.section_id', 'students.id');
            $rules = $this->rules($exam);
            $changed = 0;

            foreach ($marks as $mark) {
                $paper = $papers->get($mark['subject_id']);
                if ($paper === null) {
                    throw ValidationException::withMessages(['marks' => __('This subject is not part of the exam.')]);
                }
                if (! $allowed->has($mark['student_id'])) {
                    throw new AuthorizationException(__('You cannot enter marks for this student.'));
                }

                $absent = $mark['absent'];
                $obtained = $absent ? 0 : $mark['marks'];
                if ($obtained !== null && ($obtained < 0 || $obtained > $paper['total_marks'])) {
                    throw ValidationException::withMessages(['marks' => __(':subject: marks must be between 0 and :total.', ['subject' => $paper['name'], 'total' => $paper['total_marks']])]);
                }

                $result = Result::query()->where([
                    'exam_id' => $exam->id,
                    'student_id' => $mark['student_id'],
                    'subject_id' => $mark['subject_id'],
                ])->lockForUpdate()->first();
                $old = $result === null ? null : ['marks_obtained' => (int) $result->marks_obtained, 'is_absent' => (bool) $result->is_absent];
                $new = $obtained === null ? null : ['marks_obtained' => $obtained, 'is_absent' => $absent];

                if ($old === $new) {
                    continue;
                }
                if ($old === null && ! $this->learns($paper, $allowed[$mark['student_id']])) {
                    throw ValidationException::withMessages(['marks' => __(':subject is not taught in the section of this student.', ['subject' => $paper['name']])]);
                }
                if ($new === null) {
                    if ($exam->is_published) {
                        throw ValidationException::withMessages(['marks' => __('A published mark cannot be left empty.')]);
                    }
                    $result?->delete();
                    $changed++;

                    continue;
                }

                $grade = $absent ? null : ResultRules::grade($this->percentage($obtained, $paper['total_marks']), $rules);
                $result ??= new Result(['exam_id' => $exam->id, 'student_id' => $mark['student_id'], 'subject_id' => $mark['subject_id']]);
                $result->fill([
                    ...$new,
                    // The older column accepts only the original letter grades.
                    'grade' => $absent ? 'absent' : (in_array($grade, ['A+', 'A', 'B', 'C', 'D', 'F'], true) ? $grade : null),
                ])->save();
                $changed++;

                if ($exam->is_published) {
                    $this->audit($exam, 'post_publish_edit', $old, $new, $reason, $user, $mark['student_id'], $mark['subject_id']);
                }
            }

            if ($changed > 0 && $exam->is_published) {
                $this->recalculate($exam);
            }

            return $changed;
        });
    }

    /**
     * What still stands between this exam and publishing.
     *
     * @return array{papers: int, students: int, complete: int, without_marks: list<array{id: int, name: string}>, incomplete: list<array{id: int, name: string, missing: list<string>}>}
     */
    public function readiness(Exam $exam): array
    {
        $papers = $this->papers($exam);
        $students = $this->roster($exam)->orderBy('students.name')->get(['students.id', 'students.name', 'students.section_id']);
        $marked = Result::query()->where('exam_id', $exam->id)->get(['student_id', 'subject_id'])->groupBy('student_id');
        $complete = 0;
        $without = [];
        $incomplete = [];

        foreach ($students as $student) {
            $done = $marked->get($student->id)?->pluck('subject_id')->map(fn ($id): int => (int) $id)->all() ?? [];
            $missing = array_values($this->papersOf($exam, $papers, $student->section_id, $done)->reject(fn (array $paper): bool => in_array($paper['subject_id'], $done, true))->pluck('name')->all());

            if ($done === []) {
                $without[] = ['id' => (int) $student->id, 'name' => (string) $student->name];
            } elseif ($missing !== []) {
                $incomplete[] = ['id' => (int) $student->id, 'name' => (string) $student->name, 'missing' => $missing];
            } else {
                $complete++;
            }
        }

        return [
            'papers' => $papers->count(),
            'students' => $students->count(),
            'complete' => $complete,
            'without_marks' => $without,
            'incomplete' => $incomplete,
        ];
    }

    public function publish(Exam $exam, User $user): void
    {
        DB::transaction(function () use ($exam, $user): void {
            $exam = $this->lock($exam);
            $this->refuseCancelled($exam);

            if ($exam->is_published) {
                throw ValidationException::withMessages(['exam' => __('These results are already published.')]);
            }

            $this->savePapers($exam);
            $readiness = $this->readiness($exam);

            if ($readiness['papers'] === 0) {
                throw ValidationException::withMessages(['exam' => __('Add at least one subject to this exam first.')]);
            }
            if ($readiness['incomplete'] !== []) {
                throw ValidationException::withMessages(['exam' => __(':count students have some marks missing. Enter them or mark the student absent.', ['count' => count($readiness['incomplete'])])]);
            }
            if ($readiness['complete'] === 0) {
                throw ValidationException::withMessages(['exam' => __('Enter marks before publishing.')]);
            }

            // Sections may learn other subjects next year; these results stay as they are.
            $sections = $this->papers($exam)->pluck('sections', 'subject_id');
            foreach (ExamSubject::query()->where('exam_id', $exam->id)->whereNotNull('subject_id')->get() as $paper) {
                $paper->update(['section_ids' => $sections[$paper->subject_id] ?? null]);
            }

            $exam->forceFill([
                'result_rules' => ResultRules::from($this->tenantContext->current()?->result_settings),
                'is_published' => true,
                'published_at' => now(),
            ])->save();
            $this->recalculate($exam);
            $this->audit($exam, 'publish', ['is_published' => false], ['is_published' => true], null, $user);
        });
    }

    public function unpublish(Exam $exam, User $user, string $reason): void
    {
        DB::transaction(function () use ($exam, $user, $reason): void {
            $exam = $this->lock($exam);
            $wasPublished = (bool) $exam->is_published;
            $exam->forceFill(['is_published' => false, 'result_rules' => null])->save();
            $this->audit($exam, 'unpublish', ['is_published' => $wasPublished], ['is_published' => false], $reason, $user);
        });
    }

    /**
     * Store totals, grades and positions for every student who has marks.
     */
    public function recalculate(Exam $exam): void
    {
        $rows = $this->standings($exam);

        foreach ($rows as $row) {
            StudentExamSummary::query()->updateOrCreate(
                ['exam_id' => $exam->id, 'student_id' => $row['student_id']],
                array_diff_key($row, ['student_id' => true]),
            );
        }

        StudentExamSummary::query()->where('exam_id', $exam->id)
            ->whereNotIn('student_id', array_column($rows, 'student_id'))
            ->delete();
    }

    /**
     * Totals, grades and positions worked out from the marks, best first.
     * Nothing is stored, so an exam can be checked before it is published.
     *
     * @return list<Standing>
     */
    public function standings(Exam $exam, bool $completeOnly = false): array
    {
        $rules = $this->rules($exam);
        $papers = $this->papers($exam);
        $results = Result::query()->where('exam_id', $exam->id)->get()->groupBy('student_id');
        $sections = Student::withTrashed()->whereIn('id', $results->keys())->pluck('section_id', 'id');
        $rows = [];

        foreach ($results as $studentId => $marks) {
            $marks = $marks->keyBy('subject_id');
            $obtained = 0;
            $passed = true;
            $complete = true;
            $own = $this->papersOf($exam, $papers, $sections[$studentId] ?? null, $marks->keys()->all());
            $total = (int) $own->sum('total_marks');

            foreach ($own as $paper) {
                $result = $marks->get($paper['subject_id']);
                $complete = $complete && $result !== null;
                $obtained += $result === null ? 0 : (int) $result->marks_obtained;
                $passed = $passed && $result !== null && ! $result->is_absent && (int) $result->marks_obtained >= $paper['passing_marks'];
            }
            if ($completeOnly && ! $complete) {
                continue;
            }

            $percentage = $this->percentage($obtained, $total);
            $rows[] = [
                'student_id' => (int) $studentId,
                'group' => $rules['position_basis'] === 'section' ? (int) ($sections[$studentId] ?? 0) : 0,
                'total_marks' => $total,
                'obtained_marks' => $obtained,
                'percentage' => $percentage,
                'grade' => ResultRules::grade($percentage, $rules),
                'passed' => $passed && $percentage >= $rules['pass_percentage'],
            ];
        }

        $ranked = [];
        foreach (collect($rows)->groupBy('group') as $group) {
            $position = 0;
            $previous = null;

            foreach ($group->sortByDesc('percentage')->values() as $row) {
                if ($row['percentage'] !== $previous) {
                    $position++;
                    $previous = $row['percentage'];
                }
                unset($row['group']);
                $ranked[] = [...$row, 'position' => $position];
            }
        }
        usort($ranked, fn (array $a, array $b): int => $a['position'] <=> $b['position']);

        return $ranked;
    }

    /**
     * The results this user may see: the published ones, or a preview of the
     * students whose marks are all in.
     *
     * @return Collection<int, Standing>
     */
    public function standingsFor(Exam $exam, User $user): Collection
    {
        $rows = $exam->is_published
            ? StudentExamSummary::query()->where('exam_id', $exam->id)->orderBy('position')->get()
                ->map(fn (StudentExamSummary $summary): array => [
                    'student_id' => (int) $summary->student_id,
                    'total_marks' => (int) $summary->total_marks,
                    'obtained_marks' => (int) $summary->obtained_marks,
                    'percentage' => (float) $summary->percentage,
                    'grade' => $summary->grade,
                    'passed' => (bool) $summary->passed,
                    'position' => $summary->position === null ? null : (int) $summary->position,
                ])->all()
            : $this->standings($exam, true);
        $visible = $this->studentAccess->scope(Student::query(), $user)
            ->whereIn('students.id', array_column($rows, 'student_id'))
            ->pluck('students.id')->map(fn ($id): int => (int) $id)->flip();

        /** @var Collection<int, Standing> $standings */
        $standings = collect($rows)->filter(fn (array $row): bool => $visible->has($row['student_id']))->values();

        return $standings;
    }

    /**
     * What the marks of a class say, for the students in the given standings.
     *
     * @param  Collection<int, Standing>  $standings
     * @return Analysis
     */
    public function analysis(Exam $exam, Collection $standings): array
    {
        $rules = $this->rules($exam);
        $marks = Result::query()->where('exam_id', $exam->id)
            ->whereIn('student_id', $standings->pluck('student_id'))
            ->get(['subject_id', 'marks_obtained', 'is_absent'])
            ->groupBy('subject_id');
        $grades = $standings->countBy(fn (array $row): string => (string) $row['grade']);

        return [
            'students' => $standings->count(),
            'passed' => $standings->where('passed', true)->count(),
            'average' => $standings->isEmpty() ? null : round((float) $standings->avg('percentage'), 1),
            'highest' => $standings->isEmpty() ? null : (float) $standings->max('percentage'),
            'grades' => array_map(fn (array $grade): array => [
                'name' => $grade['name'],
                'count' => (int) ($grades[$grade['name']] ?? 0),
            ], $rules['grades']),
            'subjects' => array_values($this->papers($exam)->map(function (array $paper) use ($marks): array {
                $all = $marks->get($paper['subject_id']) ?? collect();
                $sat = $all->where('is_absent', false);

                return [
                    'subject_id' => $paper['subject_id'],
                    'name' => $paper['name'],
                    'total_marks' => $paper['total_marks'],
                    'appeared' => $sat->count(),
                    'absent' => $all->count() - $sat->count(),
                    'passed' => $sat->filter(fn (Result $result): bool => (int) $result->marks_obtained >= $paper['passing_marks'])->count(),
                    'average' => $sat->isEmpty() ? null : round((float) $sat->avg('marks_obtained'), 1),
                    'highest' => $sat->isEmpty() ? null : (int) $sat->max('marks_obtained'),
                    'lowest' => $sat->isEmpty() ? null : (int) $sat->min('marks_obtained'),
                ];
            })->all()),
        ];
    }

    /**
     * How far each exam of a list has come, for the students this user may see.
     *
     * @param  Collection<int, Exam>  $exams
     * @return array<int, Progress>
     */
    public function progress(Collection $exams, User $user): array
    {
        if ($exams->isEmpty()) {
            return [];
        }

        $ids = $exams->pluck('id');
        $papers = ExamSubject::query()->whereIn('exam_id', $ids)->whereNotNull('subject_id')
            ->groupBy('exam_id')
            ->selectRaw('exam_id, count(*) as papers, min(date) as first_date, max(date) as last_date')
            ->toBase()->get()->keyBy('exam_id');
        $visible = fn (): Builder => $this->studentAccess->scope(Student::query(), $user)->select('students.id');
        $inClass = $this->studentAccess->scope(Student::query(), $user)
            ->whereIn('students.class_id', $exams->pluck('class_id'))
            ->where('students.status', 'active')
            ->groupBy('students.class_id')
            ->selectRaw('students.class_id, count(*) as total')
            ->toBase()->pluck('total', 'class_id');
        $marks = Result::query()->whereIn('results.exam_id', $ids)
            ->whereIn('results.student_id', $visible())
            ->groupBy('results.exam_id')
            ->selectRaw('results.exam_id, count(*) as entered, count(distinct results.student_id) as marked')
            ->toBase()->get()->keyBy('exam_id');
        // Someone with marks who has since left the class still counts.
        $moved = DB::table('results')
            ->join('exams', 'exams.id', '=', 'results.exam_id')
            ->join('students', 'students.id', '=', 'results.student_id')
            ->whereIn('results.exam_id', $ids)
            ->whereIn('results.student_id', $visible())
            ->where(fn ($query) => $query->whereColumn('students.class_id', '!=', 'exams.class_id')
                ->orWhereNull('students.class_id')
                ->orWhere('students.status', '!=', 'active'))
            ->groupBy('results.exam_id')
            ->selectRaw('results.exam_id, count(distinct results.student_id) as total')
            ->pluck('total', 'exam_id');
        $summaries = StudentExamSummary::query()->whereIn('student_exam_summaries.exam_id', $ids)
            ->whereIn('student_exam_summaries.student_id', $visible())
            ->groupBy('student_exam_summaries.exam_id')
            ->selectRaw('student_exam_summaries.exam_id, count(*) as total, sum(case when passed then 1 else 0 end) as passed')
            ->toBase()->get()->keyBy('exam_id');
        $limits = Subject::sectionsByClass($exams->pluck('class_id')->map(intval(...))->unique()->values()->all());
        $limited = ExamSubject::query()->whereIn('exam_id', $ids)->whereNotNull('section_ids')->distinct()->pluck('exam_id')->flip();
        $progress = [];

        foreach ($exams as $exam) {
            $own = $papers->get($exam->id);
            // Exams made before papers were stored take them from the class.
            $count = $own === null ? $this->papers($exam)->count() : (int) $own->papers;
            $students = (int) ($inClass[$exam->class_id] ?? 0) + (int) ($moved[$exam->id] ?? 0);
            $entered = (int) ($marks->get($exam->id)->entered ?? 0);
            $marked = (int) ($marks->get($exam->id)->marked ?? 0);
            $summary = $exam->is_published ? $summaries->get($exam->id) : null;
            // Every student who has any mark has all of them.
            [$expected, $complete] = ($exam->is_published ? $limited->has($exam->id) : isset($limits[$exam->class_id]))
                ? $this->needed($exam, $user)
                : [$students * $count, $entered > 0 && $entered >= $marked * $count];

            $progress[(int) $exam->id] = [
                'papers' => $count,
                'students' => $students,
                'entered' => $entered,
                'expected' => $expected,
                'complete' => $complete,
                'firstDate' => $own?->first_date === null ? null : substr((string) $own->first_date, 0, 10),
                'lastDate' => $own?->last_date === null ? null : substr((string) $own->last_date, 0, 10),
                'results' => $summary === null ? null : (int) $summary->total,
                'passed' => $summary === null ? null : (int) $summary->passed,
            ];
        }

        return $progress;
    }

    /**
     * How many marks belong in an exam whose papers are not all for the whole
     * class, and whether every student who has any mark has all of them.
     *
     * @return array{int, bool}
     */
    private function needed(Exam $exam, User $user): array
    {
        $papers = $this->papers($exam);
        $marked = Result::query()->where('exam_id', $exam->id)->get(['student_id', 'subject_id'])->groupBy('student_id');
        $expected = 0;
        $started = false;
        $whole = true;

        foreach ($this->rosterFor($exam, $user)->get(['students.id', 'students.section_id']) as $student) {
            $done = $marked->get($student->id)?->pluck('subject_id')->map(fn ($id): int => (int) $id)->all() ?? [];
            $own = $this->papersOf($exam, $papers, $student->section_id, $done);
            $expected += $own->count();
            $started = $started || $done !== [];
            $whole = $whole && ($done === [] || $own->whereNotIn('subject_id', $done)->isEmpty());
        }

        return [$expected, $started && $whole];
    }

    /**
     * Whether the exam can be taken away for good. One that has marks, or whose
     * results were ever published, is cancelled instead so its record stays.
     */
    public function deletable(Exam $exam): bool
    {
        return ! $exam->is_published
            && ! Result::query()->where('exam_id', $exam->id)->exists()
            && ! ExamResultAudit::query()->where('exam_id', $exam->id)
                ->whereIn('action', ['publish', 'unpublish', 'post_publish_edit'])->exists();
    }

    public function delete(Exam $exam): void
    {
        DB::transaction(function () use ($exam): void {
            $exam = $this->lock($exam);
            if (! $this->deletable($exam)) {
                throw ValidationException::withMessages(['exam' => __('This exam has marks or results, so it cannot be deleted. Cancel it instead.')]);
            }
            $exam->delete();
        });
    }

    /**
     * Everything a printed result card needs. 404 until results are published.
     *
     * @return array{summary: StudentExamSummary, rows: list<array{result_id: int|null, subject: string, obtained: int|null, total: int, passing: int, grade: string|null, absent: bool, passed: bool}>}
     */
    public function card(Exam $exam, Student $student): array
    {
        abort_unless($exam->is_published, 404);
        $summary = StudentExamSummary::query()->where('exam_id', $exam->id)->where('student_id', $student->id)->firstOrFail();

        return ['summary' => $summary, 'rows' => $this->rows($exam, $student)];
    }

    /**
     * @return list<array{result_id: int|null, subject: string, obtained: int|null, total: int, passing: int, grade: string|null, absent: bool, passed: bool}>
     */
    public function rows(Exam $exam, Student $student): array
    {
        $rules = $this->rules($exam);
        $results = Result::query()->where('exam_id', $exam->id)->where('student_id', $student->id)->get()->keyBy('subject_id');

        return array_values($this->papersOf($exam, $this->papers($exam), $student->section_id, $results->keys()->all())->map(function (array $paper) use ($results, $rules, $exam): array {
            $result = $results->get($paper['subject_id']);
            $absent = (bool) ($result?->is_absent);
            $obtained = $result === null || $absent ? null : (int) $result->marks_obtained;
            $computed = $obtained === null ? null : ResultRules::grade($this->percentage($obtained, $paper['total_marks']), $rules);

            return [
                'result_id' => $result === null ? null : (int) $result->id,
                'subject' => $paper['name'],
                'obtained' => $obtained,
                'total' => $paper['total_marks'],
                'passing' => $paper['passing_marks'],
                // Results published before rules were stored keep the grade typed at the time.
                'grade' => $exam->result_rules === null && $result !== null && $result->grade !== null ? (string) $result->grade : $computed,
                'absent' => $absent,
                'passed' => $obtained !== null && $obtained >= $paper['passing_marks'],
            ];
        })->all());
    }

    private function percentage(int $obtained, int $total): float
    {
        return $total > 0 ? round($obtained / $total * 100, 2) : 0.0;
    }

    private function lock(Exam $exam): Exam
    {
        return Exam::query()->whereKey($exam->id)->lockForUpdate()->firstOrFail();
    }

    private function refuseCancelled(Exam $exam): void
    {
        if ($exam->cancelled_at !== null) {
            throw ValidationException::withMessages(['exam' => __('This exam is cancelled.')]);
        }
    }

    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    public function audit(Exam $exam, string $action, ?array $old, ?array $new, ?string $reason, User $user, ?int $studentId = null, ?int $subjectId = null): void
    {
        ExamResultAudit::query()->create([
            'exam_id' => $exam->id,
            'student_id' => $studentId,
            'subject_id' => $subjectId,
            'action' => $action,
            'old_value' => $old,
            'new_value' => $new,
            'reason' => $reason,
            'user_id' => $user->id,
        ]);
    }
}

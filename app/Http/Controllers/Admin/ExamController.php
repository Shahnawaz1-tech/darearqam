<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\ExamResultAudit;
use App\Models\ExamSubject;
use App\Models\MadrasaClass;
use App\Models\Result;
use App\Models\Student;
use App\Models\StudentExamSummary;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ExamResultService;
use App\Services\ResultCardPrinter;
use App\Support\ResultRules;
use App\Support\SafeCsv;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Exams for the owner, admins and branch admins. Teachers reach the list,
 * marks entry and export through their own routes to the same methods.
 */
class ExamController extends Controller
{
    private const TYPES = ['internal', 'wifaq', 'midterm', 'annual', 'test'];

    public function __construct(private readonly ExamResultService $results) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Exam::class);
        $tenant = $this->tenant();
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'class_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(['draft', 'published', 'cancelled'])],
        ]);
        $user = $request->user();
        $classes = $this->visibleClasses($user);

        $exams = Exam::query()
            ->with('class:id,name,branch_id,tenant_id')
            ->whereIn('class_id', $classes->pluck('id'))
            ->when($filters['search'] ?? null, fn (Builder $query, string $search) => $query->where('title', 'like', '%'.$search.'%'))
            ->when($filters['class_id'] ?? null, fn (Builder $query, $classId) => $query->where('class_id', $classId))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => match ($status) {
                'cancelled' => $query->whereNotNull('cancelled_at'),
                'published' => $query->where('is_published', true),
                default => $query->where('is_published', false)->whereNull('cancelled_at'),
            })
            ->orderByDesc('exam_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Exam $exam): array => [
                ...$this->header($exam),
                'canEdit' => Gate::allows('update', $exam),
            ]);

        return Inertia::render('exams/index', [
            'exams' => $exams,
            'classes' => $classes->map(fn (MadrasaClass $class): array => [
                'id' => $class->id,
                'name' => $class->name,
                'canCreate' => Gate::allows('createForClass', [Exam::class, $class]),
            ])->values(),
            'filters' => [
                'search' => $filters['search'] ?? '',
                'class_id' => isset($filters['class_id']) ? (string) $filters['class_id'] : '',
                'status' => $filters['status'] ?? '',
            ],
            'types' => self::TYPES,
            'canManageRules' => Gate::allows('manageRules', Exam::class),
            'base' => $this->base($request),
        ]);
    }

    public function show(Request $request, Exam $exam): Response
    {
        Gate::authorize('view', $exam);
        $user = $request->user();
        $canEdit = Gate::allows('update', $exam);
        $students = $this->results->rosterFor($exam, $user)
            ->orderBy('students.name')
            ->get(['students.id', 'students.name', 'students.admission_number', 'students.roll_number']);
        $marks = Result::query()
            ->where('exam_id', $exam->id)
            ->whereIn('student_id', $students->pluck('id'))
            ->get()
            ->groupBy('student_id');
        $summaries = $exam->is_published
            ? StudentExamSummary::query()->where('exam_id', $exam->id)->whereIn('student_id', $students->pluck('id'))->get()->keyBy('student_id')
            : collect();

        return Inertia::render('exams/show', [
            'exam' => [
                ...$this->header($exam),
                'announced' => $exam->datesheet_announced_at !== null,
                'cancelReason' => $exam->cancel_reason,
            ],
            'papers' => $this->results->papers($exam),
            'subjects' => $canEdit
                ? $this->results->classSubjects($exam)->map(fn ($subject): array => [
                    'id' => $subject->id,
                    'name' => $subject->name,
                    'total_marks' => $subject->total_marks,
                    'passing_marks' => $subject->passing_marks,
                ])->values()
                : [],
            'students' => $students->map(fn (Student $student): array => [
                'id' => $student->id,
                'name' => $student->name,
                'number' => $student->admission_number ?: $student->roll_number,
                'marks' => (object) ($marks->get($student->id)?->mapWithKeys(fn (Result $result): array => [
                    $result->subject_id => ['marks' => $result->is_absent ? null : (int) $result->marks_obtained, 'absent' => (bool) $result->is_absent],
                ])->all() ?? []),
                'summary' => ($summary = $summaries->get($student->id)) === null ? null : [
                    'obtained' => $summary->obtained_marks,
                    'total' => $summary->total_marks,
                    'percentage' => (float) $summary->percentage,
                    'grade' => $summary->grade,
                    'passed' => $summary->passed,
                    'position' => $summary->position,
                ],
            ])->values(),
            // Readiness and history name every student, so only publishers see them.
            'readiness' => $canEdit ? $this->results->readiness($exam) : null,
            'history' => $canEdit ? $this->history($exam) : [],
            'rules' => $this->results->rules($exam),
            'can' => [
                'edit' => $canEdit,
                'enterMarks' => $exam->cancelled_at === null
                    && Gate::allows('enterResults', $exam)
                    && (! $exam->is_published || Gate::allows('unlockResults', $exam)),
            ],
            'base' => $this->base($request),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', Exam::class);
        $tenant = $this->tenant();

        $validated = $request->validate([
            'class_id' => ['required', 'integer', Rule::exists('classes', 'id')->where('tenant_id', $tenant->id)],
            ...$this->detailRules(),
            'session' => ['nullable', 'string', 'max:20'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
        ]);

        $class = MadrasaClass::findOrFail($validated['class_id']);
        Gate::authorize('createForClass', [Exam::class, $class]);

        $exam = DB::transaction(function () use ($validated): Exam {
            $exam = Exam::create($validated);
            $this->results->savePapers($exam);

            return $exam;
        });

        return redirect()->route('admin.exams.show', $exam)->with('success', __('Examination created.'));
    }

    public function update(Request $request, Exam $exam): RedirectResponse
    {
        Gate::authorize('update', $exam);
        $this->refuseCancelled($exam);
        $exam->update($request->validate($this->detailRules()));

        return back()->with('success', __('Examination updated.'));
    }

    public function cancel(Request $request, Exam $exam): RedirectResponse
    {
        Gate::authorize('update', $exam);
        $this->refuseCancelled($exam);
        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']])['reason'];

        DB::transaction(function () use ($exam, $reason, $request): void {
            $locked = Exam::query()->whereKey($exam->id)->lockForUpdate()->firstOrFail();
            if ($locked->is_published) {
                throw ValidationException::withMessages(['reason' => __('Unpublish the results before cancelling this exam.')]);
            }
            $locked->update(['cancelled_at' => now(), 'cancel_reason' => $reason]);
            $this->results->audit($locked, 'cancel', null, null, $reason, $request->user());
        });

        return back()->with('success', __('Examination cancelled.'));
    }

    public function reopen(Request $request, Exam $exam): RedirectResponse
    {
        Gate::authorize('update', $exam);

        if ($exam->cancelled_at !== null) {
            DB::transaction(function () use ($exam, $request): void {
                $exam->update(['cancelled_at' => null, 'cancel_reason' => null]);
                $this->results->audit($exam, 'reopen', null, null, null, $request->user());
            });
        }

        return back()->with('success', __('Examination reopened.'));
    }

    /**
     * Save the date sheet: the whole list of papers as it should be.
     */
    public function updatePapers(Request $request, Exam $exam): RedirectResponse
    {
        Gate::authorize('update', $exam);
        $this->refuseCancelled($exam);
        $validated = $request->validate([
            'papers' => ['required', 'array', 'min:1', 'max:60'],
            'papers.*.subject_id' => ['required', 'integer', 'distinct'],
            'papers.*.date' => ['nullable', 'date'],
            'papers.*.time' => ['nullable', 'date_format:H:i'],
            'papers.*.hall' => ['nullable', 'string', 'max:80'],
            'papers.*.total_marks' => ['required', 'integer', 'min:1', 'max:1000'],
            'papers.*.passing_marks' => ['required', 'integer', 'min:0', 'lte:papers.*.total_marks'],
        ]);

        DB::transaction(function () use ($exam, $validated): void {
            $exam = Exam::query()->whereKey($exam->id)->lockForUpdate()->firstOrFail();
            if ($exam->is_published) {
                throw ValidationException::withMessages(['papers' => __('Unpublish the results before changing the subjects.')]);
            }

            $current = $this->results->savePapers($exam)->keyBy('subject_id');
            $classSubjects = $this->results->classSubjects($exam)->keyBy('id');
            $highest = Result::query()->where('exam_id', $exam->id)
                ->groupBy('subject_id')
                ->selectRaw('subject_id, max(marks_obtained) as highest')
                ->pluck('highest', 'subject_id');
            $kept = [];

            foreach ($validated['papers'] as $paper) {
                $subjectId = (int) $paper['subject_id'];
                $name = $classSubjects->get($subjectId)->name ?? $current->get($subjectId)['name'] ?? null;
                if ($name === null) {
                    throw ValidationException::withMessages(['papers' => __('This subject is not taught in the class.')]);
                }
                if ((int) $paper['total_marks'] < (int) ($highest[$subjectId] ?? 0)) {
                    throw ValidationException::withMessages(['papers' => __(':subject: a student already has more marks than this total.', ['subject' => $name])]);
                }

                ExamSubject::query()->updateOrCreate(
                    ['exam_id' => $exam->id, 'subject_id' => $subjectId],
                    [
                        'subject' => $name,
                        'date' => $paper['date'] ?? null,
                        'time' => $paper['time'] ?? null,
                        'hall' => $paper['hall'] ?? null,
                        'total_marks' => $paper['total_marks'],
                        'passing_marks' => $paper['passing_marks'],
                    ],
                );
                $kept[] = $subjectId;
            }

            $removed = $current->keys()->map(fn ($id): int => (int) $id)->diff($kept);
            if ($highest->keys()->map(fn ($id): int => (int) $id)->intersect($removed)->isNotEmpty()) {
                throw ValidationException::withMessages(['papers' => __('A subject with marks cannot be removed. Clear its marks first.')]);
            }
            ExamSubject::query()->where('exam_id', $exam->id)->whereIn('subject_id', $removed)->delete();

            $dates = array_filter(array_column($validated['papers'], 'date'));
            if ($dates !== []) {
                $exam->update(['exam_date' => min($dates)]);
            }
        });

        return back()->with('success', __('Date sheet saved.'));
    }

    public function announce(Request $request, Exam $exam): RedirectResponse
    {
        Gate::authorize('update', $exam);
        $this->refuseCancelled($exam);
        $announce = $request->boolean('announce');

        if ($announce && $exam->exam_date === null && $this->results->papers($exam)->whereNotNull('date')->isEmpty()) {
            throw ValidationException::withMessages(['exam' => __('Set the exam date before showing it to students.')]);
        }

        $exam->update(['datesheet_announced_at' => $announce ? now() : null]);

        return back()->with('success', $announce ? __('Students and parents can now see the date sheet.') : __('The date sheet is hidden from students and parents.'));
    }

    /**
     * Save a sheet of marks, any number of students at once.
     */
    public function saveMarks(Request $request, Exam $exam): RedirectResponse
    {
        Gate::authorize('enterResults', $exam);
        $this->refuseLocked($exam);
        $validated = $request->validate([
            'entries' => ['required', 'array', 'min:1', 'max:1000'],
            'entries.*.student_id' => ['required', 'integer'],
            'entries.*.subject_id' => ['required', 'integer'],
            'entries.*.marks' => ['nullable', 'integer', 'min:0'],
            'entries.*.absent' => ['required', 'boolean'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->results->saveMarks($exam, array_values(array_map(fn (array $entry): array => [
            'student_id' => (int) $entry['student_id'],
            'subject_id' => (int) $entry['subject_id'],
            'marks' => isset($entry['marks']) ? (int) $entry['marks'] : null,
            'absent' => (bool) $entry['absent'],
        ], $validated['entries'])), $request->user(), $validated['reason'] ?? null);

        return back()->with('success', __('Examination marks saved.'));
    }

    /**
     * One student's marks. Kept for existing callers.
     */
    public function storeResult(Request $request, Exam $exam): RedirectResponse
    {
        Gate::authorize('enterResults', $exam);
        $this->refuseLocked($exam);
        $tenant = $this->tenant();

        $validated = $request->validate([
            'student_id' => ['required', 'integer', Rule::exists('students', 'id')->where(fn ($query) => $query
                ->where('tenant_id', $tenant->id)
                ->whereNull('deleted_at'))],
            'results' => ['required', 'array', 'min:1'],
            'results.*.subject_id' => ['required', 'integer', Rule::exists('subjects', 'id')->where('tenant_id', $tenant->id)],
            'results.*.marks_obtained' => ['required', 'integer', 'min:0'],
            'results.*.is_absent' => ['nullable', 'boolean'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);
        $student = Student::query()->whereKey($validated['student_id'])->firstOrFail();
        Gate::authorize('manageExams', $student);

        $this->results->saveMarks($exam, array_values(array_map(fn (array $row): array => [
            'student_id' => (int) $student->id,
            'subject_id' => (int) $row['subject_id'],
            'marks' => (int) $row['marks_obtained'],
            'absent' => (bool) ($row['is_absent'] ?? false),
        ], $validated['results'])), $request->user(), $validated['reason'] ?? null);

        return back()->with('success', __('Examination marks saved.'));
    }

    public function publish(Request $request, Exam $exam): RedirectResponse
    {
        Gate::authorize('publish', $exam);
        $this->results->publish($exam, $request->user());

        return back()->with('success', __('Examination results published.'));
    }

    public function unpublish(Request $request, Exam $exam): RedirectResponse
    {
        Gate::authorize('unpublish', $exam);
        $validated = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:1000']]);
        $this->results->unpublish($exam, $request->user(), $validated['reason']);

        return back()->with('success', __('Examination results unpublished.'));
    }

    /**
     * The marks sheet as a CSV file, for the students this user may see.
     */
    public function export(Request $request, Exam $exam): StreamedResponse
    {
        Gate::authorize('view', $exam);
        $papers = $this->results->papers($exam);
        $students = $this->results->rosterFor($exam, $request->user())->orderBy('students.name')->get();
        $marks = Result::query()->where('exam_id', $exam->id)->whereIn('student_id', $students->pluck('id'))->get()->groupBy('student_id');
        $summaries = $exam->is_published
            ? StudentExamSummary::query()->where('exam_id', $exam->id)->get()->keyBy('student_id')
            : collect();

        return response()->streamDownload(function () use ($papers, $students, $marks, $summaries): void {
            $output = fopen('php://output', 'w');
            if ($output === false) {
                return;
            }
            // Tells spreadsheet programs the file is UTF-8, so Urdu names stay readable.
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, SafeCsv::row(['Student', 'Admission Number', ...$papers->map(fn (array $paper): string => $paper['name'].' ('.$paper['total_marks'].')')->all(), 'Obtained', 'Total', 'Percentage', 'Grade', 'Result', 'Position']));

            foreach ($students as $student) {
                $own = $marks->get($student->id)?->keyBy('subject_id') ?? collect();
                $summary = $summaries->get($student->id);
                fputcsv($output, SafeCsv::row([
                    $student->name,
                    $student->admission_number ?: $student->roll_number,
                    ...$papers->map(fn (array $paper) => ($result = $own->get($paper['subject_id'])) === null ? '' : ($result->is_absent ? 'Absent' : $result->marks_obtained))->all(),
                    $summary?->obtained_marks,
                    $summary?->total_marks,
                    $summary?->percentage,
                    $summary?->grade,
                    $summary === null ? '' : ($summary->passed ? 'Pass' : 'Fail'),
                    $summary?->position,
                ]));
            }

            fclose($output);
        }, 'marks-exam-'.$exam->id.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Every published result card of the exam, one per page.
     */
    public function printCards(Request $request, Exam $exam, ResultCardPrinter $printer): HttpResponse
    {
        Gate::authorize('view', $exam);
        abort_unless($exam->is_published, 404);
        $order = StudentExamSummary::query()->where('exam_id', $exam->id)->orderBy('position')->pluck('student_id')->flip();
        $students = app(StudentAccess::class)->scope(Student::query(), $request->user())
            ->whereIn('students.id', $order->keys())
            ->get()
            ->sortBy(fn (Student $student): int => (int) $order[$student->id]);
        abort_if($students->isEmpty(), 404);

        return $printer->cards($exam, $students->values());
    }

    public function printDateSheet(Exam $exam, ResultCardPrinter $printer): HttpResponse
    {
        Gate::authorize('view', $exam);
        abort_if($exam->cancelled_at !== null, 404);

        return $printer->dateSheet($exam);
    }

    public function reportCard(Exam $exam, Student $student): StreamedResponse
    {
        Gate::authorize('view', $student);
        Gate::authorize('view', $exam);
        $tenant = $this->tenant();
        abort_unless((int) $exam->tenant_id === (int) $tenant->id, 404);
        abort_unless((int) $student->tenant_id === (int) $tenant->id, 404);

        return $this->reportCardCsv($exam, $student);
    }

    public function reportCardForStudent(Request $request, Exam $exam): StreamedResponse
    {
        $tenant = $this->tenant();
        $student = Student::where('user_id', $request->user()->id)->first();
        abort_unless($student !== null, 403);
        Gate::authorize('view', $student);
        abort_unless((int) $exam->tenant_id === (int) $tenant->id, 404);

        return $this->reportCardCsv($exam, $student);
    }

    private function reportCardCsv(Exam $exam, Student $student): StreamedResponse
    {
        $card = $this->results->card($exam, $student);
        $summary = $card['summary'];
        $madrasa = $this->tenant()->name;
        $filename = 'report-card-'.$student->admission_number.'-'.$exam->id.'.csv';

        return response()->streamDownload(function () use ($card, $summary, $student, $exam, $madrasa): void {
            $output = fopen('php://output', 'w');
            if ($output === false) {
                return;
            }
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, SafeCsv::row([$madrasa.' - Report Card']));
            fputcsv($output, SafeCsv::row(['Student', $student->name]));
            fputcsv($output, SafeCsv::row(['Admission Number', $student->admission_number ?: $student->roll_number]));
            fputcsv($output, SafeCsv::row(['Exam', $exam->title]));
            fputcsv($output, SafeCsv::row(['Class', $exam->class?->name]));
            fputcsv($output, []);
            fputcsv($output, ['Subject', 'Obtained', 'Total', 'Grade']);
            foreach ($card['rows'] as $row) {
                fputcsv($output, SafeCsv::row([$row['subject'], $row['absent'] ? 'Absent' : $row['obtained'], $row['total'], $row['grade']]));
            }
            fputcsv($output, []);
            fputcsv($output, ['Obtained', $summary->obtained_marks]);
            fputcsv($output, ['Total', $summary->total_marks]);
            fputcsv($output, ['Percentage', $summary->percentage.'%']);
            fputcsv($output, SafeCsv::row(['Grade', $summary->grade]));
            fputcsv($output, ['Position', $summary->position]);
            fputcsv($output, ['Result', $summary->passed ? 'Pass' : 'Fail']);
            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function editRules(): Response
    {
        Gate::authorize('manageRules', Exam::class);

        return Inertia::render('exams/rules', [
            'rules' => ResultRules::from($this->tenant()->result_settings),
        ]);
    }

    public function updateRules(Request $request): RedirectResponse
    {
        Gate::authorize('manageRules', Exam::class);
        $validated = $request->validate([
            'grades' => ['required', 'array', 'min:2', 'max:12'],
            'grades.*.name' => ['required', 'string', 'max:40', 'distinct:ignore_case'],
            'grades.*.min' => ['required', 'numeric', 'min:0', 'max:100', 'distinct'],
            'pass_percentage' => ['required', 'numeric', 'min:0', 'max:100'],
            'position_basis' => ['required', Rule::in(ResultRules::POSITION_BASES)],
        ]);

        // Without a grade starting at zero, low scores would have no grade.
        if (! in_array(0.0, array_map('floatval', array_column($validated['grades'], 'min')), true)) {
            throw ValidationException::withMessages(['grades' => __('One grade must start at 0%.')]);
        }

        $this->tenant()->update(['result_settings' => ResultRules::from($validated)]);

        return back()->with('success', __('Result rules saved. They apply to results published from now on.'));
    }

    /** @return array<string, mixed> */
    private function detailRules(): array
    {
        return [
            'title' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(self::TYPES)],
            'exam_date' => ['nullable', 'date'],
            'academic_year' => ['nullable', 'string', 'max:20'],
            'hall' => ['nullable', 'string', 'max:80'],
        ];
    }

    /** @return array<string, mixed> */
    private function header(Exam $exam): array
    {
        return [
            'id' => $exam->id,
            'title' => $exam->title,
            'type' => $exam->type,
            'classId' => $exam->class_id,
            'className' => $exam->class?->name,
            'examDate' => $exam->exam_date?->toDateString(),
            'academicYear' => $exam->academic_year ?: $exam->session,
            'hall' => $exam->hall,
            'status' => $exam->cancelled_at !== null ? 'cancelled' : ($exam->is_published ? 'published' : 'draft'),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function history(Exam $exam): array
    {
        $entries = ExamResultAudit::query()->where('exam_id', $exam->id)->latest('id')->limit(100)->get();
        $users = User::query()->whereIn('id', $entries->pluck('user_id')->filter())->pluck('name', 'id');
        $students = Student::withTrashed()->whereIn('id', $entries->pluck('student_id')->filter())->pluck('name', 'id');
        $subjects = $this->results->papers($exam)->pluck('name', 'subject_id');

        return array_values(array_map(fn (ExamResultAudit $entry): array => [
            'id' => $entry->id,
            'action' => $entry->action,
            'by' => $users[$entry->user_id] ?? null,
            'at' => $entry->created_at?->toIso8601String(),
            'reason' => $entry->reason,
            'student' => $students[$entry->student_id] ?? null,
            'subject' => $subjects[$entry->subject_id] ?? null,
            'old' => $this->auditedMarks($entry->getAttribute('old_value')),
            'new' => $this->auditedMarks($entry->getAttribute('new_value')),
        ], $entries->all()));
    }

    private function auditedMarks(mixed $value): ?int
    {
        return is_array($value) && isset($value['marks_obtained']) ? (int) $value['marks_obtained'] : null;
    }

    /**
     * Classes whose exams this user may open.
     *
     * @return Collection<int, MadrasaClass>
     */
    private function visibleClasses(User $user): Collection
    {
        $classes = MadrasaClass::query()->orderBy('name')->get();
        if ($user->isMadrasaAdmin()) {
            return $classes->toBase();
        }

        // Ask the policy the same question it answers for one exam.
        return $classes->filter(function (MadrasaClass $class) use ($user): bool {
            $probe = (new Exam)->forceFill(['tenant_id' => $class->tenant_id, 'class_id' => $class->id]);
            $probe->setRelation('class', $class);

            return Gate::forUser($user)->allows('view', $probe);
        })->values()->toBase();
    }

    private function base(Request $request): string
    {
        return $request->routeIs('teacher.*') ? '/teacher/exams' : '/admin/exams';
    }

    private function tenant(): Tenant
    {
        $tenant = app(TenantContext::class)->current();
        abort_unless($tenant instanceof Tenant, 403);

        return $tenant;
    }

    private function refuseCancelled(Exam $exam): void
    {
        if ($exam->cancelled_at !== null) {
            throw ValidationException::withMessages(['exam' => __('This exam is cancelled.')]);
        }
    }

    private function refuseLocked(Exam $exam): void
    {
        if ($exam->is_published && ! Gate::allows('unlockResults', $exam)) {
            abort(422, __('Published results are locked. Unpublish the exam or request result edit access.'));
        }
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\Exam;
use App\Models\ExamMarkAttempt;
use App\Models\ExamRecheck;
use App\Models\ExamResultAudit;
use App\Models\ExamSubject;
use App\Models\MadrasaClass;
use App\Models\Result;
use App\Models\Student;
use App\Models\StudentExamSummary;
use App\Models\StudentSection;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Attendance\AttendanceSettings;
use App\Services\Attendance\SessionClock;
use App\Services\ExamResultService;
use App\Services\Exams\MarksEntry;
use App\Services\Exams\MarkSheet;
use App\Services\Exams\MarkSheets;
use App\Services\Exams\Rechecks;
use App\Services\ExamTimetable;
use App\Services\ResultCardPrinter;
use App\Support\ClassAccess;
use App\Support\ResultRules;
use App\Support\SafeCsv;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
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

    public function __construct(
        private readonly ExamResultService $results,
        private readonly MarksEntry $entry,
        private readonly MarkSheets $sheets,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Exam::class);
        $tenant = $this->tenant();
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'class_id' => ['nullable', 'integer'],
            'session_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(['draft', 'published', 'cancelled'])],
        ]);
        $user = $request->user();
        $classes = $this->visibleClasses($user);
        $sectionLimits = app(ClassAccess::class)->sectionLimits($user);
        $creatable = $classes->filter(fn (MadrasaClass $class): bool => $class->is_active && Gate::allows('createForClass', [Exam::class, $class]));

        $exams = Exam::query()
            ->with(['class:id,name,branch_id,tenant_id', 'sections:id,name', 'academicSession:id,name'])
            ->whereIn('class_id', $classes->pluck('id'))
            // An exam for other sections only is not for a teacher of this one.
            ->forSections($sectionLimits)
            ->when($filters['search'] ?? null, fn (Builder $query, string $search) => $query->where('title', 'like', '%'.$search.'%'))
            ->when($filters['class_id'] ?? null, fn (Builder $query, $classId) => $query->where('class_id', $classId))
            ->when($filters['session_id'] ?? null, fn (Builder $query, $sessionId) => $query->where('academic_session_id', $sessionId))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => match ($status) {
                'cancelled' => $query->whereNotNull('cancelled_at'),
                'published' => $query->where('is_published', true),
                default => $query->where('is_published', false)->whereNull('cancelled_at'),
            })
            // An exam made just now often has no date yet. It must not sink to the end.
            ->orderByRaw('case when exam_date is null and cancelled_at is null then 0 else 1 end')
            ->orderByDesc('exam_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();
        $page = $exams->getCollection()->toBase();
        $progress = $this->results->progress($page, $user);
        // A teacher sees at once which of their own papers still wait for marks.
        $sheets = $this->base($request) === '/teacher/exams' ? $this->sheets->all($page, $user) : [];
        $exams->through(fn (Exam $exam): array => [
            ...$this->header($exam),
            'canEdit' => Gate::allows('update', $exam),
            // Whether it has marks is asked again when it is really deleted.
            'canDelete' => Gate::allows('delete', $exam) && ! $exam->is_published && $progress[(int) $exam->id]['entered'] === 0,
            'progress' => $progress[(int) $exam->id],
            'papers' => isset($sheets[(int) $exam->id]) ? $this->ownPapers($sheets[(int) $exam->id]) : null,
        ]);

        return Inertia::render('exams/index', [
            'exams' => $exams,
            'classes' => $classes->map(fn (MadrasaClass $class): array => [
                'id' => $class->id,
                'name' => $class->name,
            ])->values(),
            'creatable' => $this->creatableClasses($creatable),
            'counts' => $this->counts($classes),
            'coming' => $this->comingPapers($classes),
            'sessions' => $this->sessions(),
            'rechecks' => app(Rechecks::class)->waiting($user),
            'today' => app(SessionClock::class)->today(),
            'filters' => [
                'session_id' => isset($filters['session_id']) ? (string) $filters['session_id'] : '',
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
            ->get(['students.id', 'students.name', 'students.father_name', 'students.admission_number', 'students.roll_number', 'students.section_id']);
        $sheet = $this->sheets->open($exam, $user);
        $papers = $sheet->visiblePapers();
        $subjectIds = $papers->pluck('subject_id')->all();
        $rechecks = ExamRecheck::query()->where('exam_id', $exam->id)->whereIn('student_id', $students->pluck('id'))->whereIn('subject_id', $subjectIds)
            ->where('status', '!=', 'withdrawn')->orderBy('id')->get(['id', 'tenant_id', 'exam_id', 'student_id', 'subject_id', 'status', 'requested_by'])
            ->each(fn (ExamRecheck $recheck) => $recheck->setRelation('exam', $exam))->groupBy('student_id');
        $teachers = $canEdit ? $this->teacherNames($sheet) : [];
        // Before publishing, only the people who publish see how the results would come out.
        $standings = $exam->is_published || $canEdit ? $this->results->standingsFor($exam, $user) : collect();
        $summaries = $standings->keyBy('student_id');

        return Inertia::render('exams/show', [
            'exam' => [
                ...$this->header($exam),
                'announced' => $exam->datesheet_announced_at !== null,
                'cancelReason' => $exam->cancel_reason,
            ],
            'papers' => $papers->map(fn (array $paper): array => [
                ...$paper,
                'state' => $sheet->state($paper['subject_id']),
                'teachers' => $teachers[$paper['subject_id']] ?? [],
            ])->values(),
            // Someone who sees only some papers cannot count the whole exam from them.
            'progress' => $papers->count() < $sheet->papers->count()
                ? Arr::only($this->results->progress(new Collection([$exam]), $user)[(int) $exam->id], ['entered', 'complete'])
                : null,
            // Why teachers cannot enter marks at all, and how often they may submit them.
            'entry' => ['closed' => $sheet->closed(), 'attempts' => MarkSheet::ATTEMPTS, 'office' => $sheet->isOffice()],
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
                'father' => $student->father_name,
                'number' => $student->admission_number ?: $student->roll_number,
                'sectionId' => $student->section_id,
                ...$this->cells($sheet, $subjectIds, (int) $student->id),
                'rechecks' => (object) ($rechecks->get($student->id)?->mapWithKeys(fn (ExamRecheck $recheck): array => [
                    $recheck->subject_id => ['id' => $recheck->id, 'status' => $recheck->status, 'canCorrect' => $recheck->status === 'approved' && Gate::allows('correct', $recheck)],
                ])->all() ?? []),
                'summary' => ($summary = $summaries->get($student->id)) === null ? null : [
                    'obtained' => $summary['obtained_marks'],
                    'total' => $summary['total_marks'],
                    'percentage' => $summary['percentage'],
                    'grade' => $summary['grade'],
                    'passed' => $summary['passed'],
                    'position' => $summary['position'],
                    'incomplete' => $summary['missing'] !== [],
                ],
            ])->values(),
            'sections' => $this->sectionResults($exam, $students, $standings),
            'classSections' => $canEdit ? $this->sectionsOf([$exam->class_id])[$exam->class_id] ?? [] : [],
            // Readiness and history name every student, so only publishers see them.
            'readiness' => $canEdit ? $this->results->readiness($exam) : null,
            'history' => fn () => $canEdit ? $this->history($request, $exam) : null,
            'historyCount' => $canEdit ? ExamResultAudit::query()->where('exam_id', $exam->id)->count() : 0,
            'historyFilters' => $this->historyFilters($request),
            'markHistory' => fn () => $this->markHistory($request, $exam, $sheet),
            'rules' => $this->results->rules($exam),
            'analysis' => $standings->isEmpty() ? null : $this->results->analysis($exam, $standings),
            'types' => self::TYPES,
            'sessions' => $canEdit ? $this->sessions($exam) : [],
            'workingDays' => app(AttendanceSettings::class)->all()['working_days'],
            'today' => app(SessionClock::class)->today(),
            'can' => [
                'edit' => $canEdit,
                'delete' => Gate::allows('delete', $exam) && $this->results->deletable($exam),
                'enterMarks' => Gate::allows('enterResults', $exam) && ($canEdit ? $exam->cancelled_at === null : $sheet->closed() === null),
                'askRecheck' => ! $canEdit && $exam->cancelled_at === null,
            ],
            'base' => $this->base($request),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', Exam::class);
        $tenant = $this->tenant();

        $ofMadrasa = Rule::exists('classes', 'id')->where('tenant_id', $tenant->id);

        $validated = $request->validate([
            'class_id' => ['required_without:class_ids', 'integer', $ofMadrasa],
            // The same exam for several classes at once. Each class gets its own.
            'class_ids' => ['required_without:class_id', 'array', 'min:1', 'max:100'],
            'class_ids.*' => ['integer', 'distinct', $ofMadrasa],
            // Only for some sections of these classes. A class with none of them named takes part as a whole.
            ...$this->sectionRules(),
            ...$this->detailRules(),
            'session' => ['nullable', 'string', 'max:20'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
        ]);

        $classes = MadrasaClass::query()->whereIn('id', $validated['class_ids'] ?? [$validated['class_id']])->orderBy('id')->get();
        foreach ($classes as $class) {
            Gate::authorize('createForClass', [Exam::class, $class]);
        }
        $details = $this->details($validated);
        $sections = $this->chosenSections($validated, $classes->modelKeys());

        $exams = DB::transaction(fn (): Collection => $classes->toBase()->map(function (MadrasaClass $class) use ($details, $sections): Exam {
            $exam = Exam::create([...$details, 'class_id' => $class->id]);
            $exam->limitTo($sections[$class->id] ?? []);
            $this->results->savePapers($exam);

            return $exam;
        }));

        return $exams->count() === 1
            ? redirect()->route('admin.exams.show', $exams->first())->with('success', __('Examination created.'))
            : redirect()->route('admin.exams.index')->with('success', __('Exam created for :count classes.', ['count' => $exams->count()]));
    }

    public function update(Request $request, Exam $exam, ExamTimetable $timetable): RedirectResponse
    {
        Gate::authorize('update', $exam);
        $this->refuseCancelled($exam);
        $validated = $request->validate([...$this->sectionRules(), ...$this->detailRules($exam)]);
        $details = $this->details($validated);

        DB::transaction(function () use ($exam, $validated, $details, $timetable): void {
            $timetable->lock();
            $exam = $this->results->lock($exam);
            $exam->update($details);
            if (! array_key_exists('section_ids', $validated)) {
                return;
            }
            $sections = $this->chosenSections($validated, [$exam->class_id])[$exam->class_id] ?? [];
            if (collect($sections)->sort()->values()->all() === collect($exam->sectionIds() ?? [])->sort()->values()->all()) {
                return;
            }
            if ($exam->is_published) {
                throw ValidationException::withMessages(['section_ids' => __('Unpublish the results before changing the sections.')]);
            }
            $exam->limitTo($sections);
            foreach (ExamSubject::query()->where('exam_id', $exam->id)->whereNotNull('date')->get() as $paper) {
                $timetable->refuseClash($exam, $paper, 'section_ids', 'section_ids');
            }
        });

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
     * Take away an exam made by mistake. One with marks is cancelled instead.
     */
    public function destroy(Exam $exam): RedirectResponse
    {
        Gate::authorize('delete', $exam);
        $this->results->delete($exam);

        return redirect()->route('admin.exams.index')->with('success', __('Exam deleted.'));
    }

    /**
     * Save the date sheet: the whole list of papers as it should be.
     */
    public function updatePapers(Request $request, Exam $exam, ExamTimetable $timetable): RedirectResponse
    {
        Gate::authorize('update', $exam);
        $this->refuseCancelled($exam);
        $validated = $request->validate([
            'papers' => ['required', 'array', 'min:1', 'max:60'],
            'papers.*.subject_id' => ['required', 'integer', 'distinct'],
            'papers.*.date' => ['nullable', 'date'],
            'papers.*.time' => ['nullable', 'date_format:H:i'],
            'papers.*.ends_at' => ['nullable', 'date_format:H:i', 'after:papers.*.time'],
            'papers.*.hall' => ['nullable', 'string', 'max:80'],
            'papers.*.total_marks' => ['required', 'integer', 'min:1', 'max:1000'],
            'papers.*.passing_marks' => ['required', 'integer', 'min:0', 'lte:papers.*.total_marks'],
        ]);

        DB::transaction(function () use ($exam, $validated, $timetable): void {
            $timetable->lock();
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
            $saved = [];

            foreach ($validated['papers'] as $paper) {
                $subjectId = (int) $paper['subject_id'];
                $name = $classSubjects->get($subjectId)->name ?? $current->get($subjectId)['name'] ?? null;
                if ($name === null) {
                    throw ValidationException::withMessages(['papers' => __('This subject is not taught in the class.')]);
                }
                if ((int) $paper['total_marks'] < (int) ($highest[$subjectId] ?? 0)) {
                    throw ValidationException::withMessages(['papers' => __(':subject: a student already has more marks than this total.', ['subject' => $name])]);
                }

                $saved[] = ExamSubject::query()->updateOrCreate(
                    ['exam_id' => $exam->id, 'subject_id' => $subjectId],
                    [
                        'subject' => $name,
                        'date' => $paper['date'] ?? null,
                        'time' => $paper['time'] ?? null,
                        'ends_at' => isset($paper['time']) ? $paper['ends_at'] ?? null : null,
                        'hall' => $paper['hall'] ?? null,
                        'total_marks' => $paper['total_marks'],
                        'passing_marks' => $paper['passing_marks'],
                    ],
                );
                $kept[] = $subjectId;
            }

            $removed = $current->keys()->map(fn ($id): int => (int) $id)->diff($kept);
            if ($highest->keys()->map(fn ($id): int => (int) $id)->intersect($removed)->isNotEmpty()
                || ExamMarkAttempt::query()->where('exam_id', $exam->id)->whereIn('subject_id', $removed)->exists()) {
                throw ValidationException::withMessages(['papers' => __('A subject with marks cannot be removed. Clear its marks first.')]);
            }
            ExamSubject::query()->where('exam_id', $exam->id)->whereIn('subject_id', $removed)->delete();
            // Only now: two papers may have changed places.
            foreach ($saved as $paper) {
                $timetable->refuseClash($exam, $paper, 'papers', 'papers');
            }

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

        $this->entry->save($exam, array_values(array_map(fn (array $entry): array => [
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

        $this->entry->save($exam, array_values(array_map(fn (array $row): array => [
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
        $validated = $request->validate(['incomplete' => ['sometimes', 'boolean'], 'reason' => ['nullable', 'string', 'max:1000']]);
        $this->results->publish($exam, $request->user(), $request->boolean('incomplete'), $validated['reason'] ?? null);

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
        $sheet = $this->sheets->open($exam, $request->user());
        $papers = $sheet->visiblePapers();
        $students = $this->results->rosterFor($exam, $request->user())->orderBy('students.name')->get();
        $marks = Result::query()->where('exam_id', $exam->id)->whereIn('student_id', $students->pluck('id'))->get()->groupBy('student_id');
        // Before publishing, only those who may publish see how it would come out.
        $standings = $exam->is_published || ($exam->cancelled_at === null && Gate::allows('update', $exam))
            ? $this->results->standingsFor($exam, $request->user())->keyBy('student_id')
            : collect();

        return response()->streamDownload(function () use ($papers, $students, $marks, $standings, $sheet): void {
            $output = fopen('php://output', 'w');
            if ($output === false) {
                return;
            }
            // Tells spreadsheet programs the file is UTF-8, so Urdu names stay readable.
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, SafeCsv::row(['Student', 'Admission Number', ...$papers->map(fn (array $paper): string => $paper['name'].' ('.$paper['total_marks'].')')->all(), 'Obtained', 'Total', 'Percentage', 'Grade', 'Result', 'Position']));

            foreach ($students as $student) {
                $own = $marks->get($student->id)?->keyBy('subject_id') ?? collect();
                $standing = $standings->get($student->id);
                fputcsv($output, SafeCsv::row([
                    $student->name,
                    $student->admission_number ?: $student->roll_number,
                    ...$papers->map(fn (array $paper) => ($result = $own->get($paper['subject_id'])) === null || ! $sheet->sees($paper['subject_id'], (int) $student->id) ? '' : ($result->is_absent ? 'Absent' : $result->marks_obtained))->all(),
                    ...($standing === null ? ['', '', '', '', '', ''] : [
                        $standing['obtained_marks'],
                        $standing['total_marks'],
                        $standing['missing'] !== [] ? '' : number_format($standing['percentage'], 2, '.', ''),
                        $standing['grade'],
                        $standing['missing'] !== [] ? 'Incomplete' : ($standing['passed'] ? 'Pass' : 'Fail'),
                        $standing['position'],
                    ]),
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
        $order = StudentExamSummary::query()->where('exam_id', $exam->id)->orderByRaw('position is null')->orderBy('position')->pluck('student_id')->flip();
        $students = app(StudentAccess::class)->scope(Student::query(), $request->user())
            ->whereIn('students.id', $order->keys())
            ->get()
            ->sortBy(fn (Student $student): int => (int) $order[$student->id]);
        abort_if($students->isEmpty(), 404);

        return $printer->cards($exam, $students->values());
    }

    /**
     * The whole class on one sheet. Before publishing it is a draft that only
     * the people who publish may print, to check it on paper.
     */
    public function printResultSheet(Request $request, Exam $exam, ResultCardPrinter $printer): HttpResponse
    {
        Gate::authorize('view', $exam);
        abort_if($exam->cancelled_at !== null, 404);
        if (! $exam->is_published) {
            Gate::authorize('update', $exam);
        }
        $standings = $this->results->standingsFor($exam, $request->user());
        abort_if($standings->isEmpty(), 404);

        return $printer->resultSheet($exam, $standings);
    }

    /**
     * An empty sheet for one paper, or for each, to write marks on by hand.
     */
    public function printMarksSheet(Request $request, Exam $exam, ResultCardPrinter $printer): HttpResponse
    {
        Gate::authorize('view', $exam);
        abort_if($exam->cancelled_at !== null, 404);
        $subjectId = $request->validate(['subject_id' => ['nullable', 'integer']])['subject_id'] ?? null;
        $papers = $this->sheets->open($exam, $request->user())->visiblePapers();
        if ($subjectId !== null) {
            $papers = $papers->where('subject_id', (int) $subjectId)->values();
        }
        abort_if($papers->isEmpty(), 404);

        return $printer->marksSheet($exam, $papers, $this->results->rosterFor($exam, $request->user())->orderBy('students.name')->get());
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
            fputcsv($output, ['Percentage', $summary->missing_subjects ? '' : $summary->percentage.'%']);
            fputcsv($output, SafeCsv::row(['Grade', $summary->grade]));
            fputcsv($output, ['Position', $summary->position]);
            fputcsv($output, ['Result', $summary->missing_subjects ? 'Incomplete' : ($summary->passed ? 'Pass' : 'Fail')]);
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
    private function sectionRules(): array
    {
        return [
            'section_ids' => ['sometimes', 'array', 'max:500'],
            'section_ids.*' => ['integer', 'distinct', Rule::exists('student_sections', 'id')->where('tenant_id', $this->tenant()->id)],
        ];
    }

    /**
     * The chosen sections by class. All of them, or none, is the class as a whole.
     *
     * @param  array<string, mixed>  $validated
     * @param  array<int, int>  $classIds
     * @return array<int, list<int>>
     */
    private function chosenSections(array $validated, array $classIds): array
    {
        $ids = array_map(intval(...), $validated['section_ids'] ?? []);
        $there = $this->sectionsOf($classIds);
        if (array_diff($ids, array_merge([], ...array_map(fn (array $rows): array => array_column($rows, 'id'), array_values($there)))) !== []) {
            throw ValidationException::withMessages(['section_ids' => __('Choose sections of the chosen class.')]);
        }
        $chosen = [];
        foreach ($there as $classId => $rows) {
            $own = array_values(array_intersect(array_column($rows, 'id'), $ids));
            $chosen[$classId] = count($own) === count($rows) ? [] : $own;
        }

        return $chosen;
    }

    /**
     * The sections of classes, as an exam can be given to them.
     *
     * @param  array<int, int>  $classIds
     * @return array<int, list<array{id: int, name: string}>>
     */
    private function sectionsOf(array $classIds): array
    {
        return StudentSection::query()->whereIn('class_id', $classIds)->where('is_active', true)->orderBy('sort_order')->orderBy('name')
            ->get(['id', 'name', 'class_id'])->groupBy('class_id')
            ->map(fn ($rows): array => array_values($rows->map(fn (StudentSection $section): array => ['id' => $section->id, 'name' => $section->name])->all()))->all();
    }

    /**
     * The fields of the exam itself. An exam belongs to a session of the madrasa;
     * the name is kept beside it, as older exams have only that.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function details(array $validated): array
    {
        $details = array_diff_key($validated, ['class_id' => true, 'class_ids' => true, 'section_ids' => true]);
        if (isset($details['academic_session_id'])) {
            $name = (string) AcademicSession::query()->whereKey($details['academic_session_id'])->value('name');
            $details['academic_year'] = mb_substr($name, 0, 20);
        } elseif (filled($details['academic_year'] ?? null)) {
            $details['academic_session_id'] = AcademicSession::query()->where('name', 'like', addcslashes($details['academic_year'], '%_\\').'%')->get(['id', 'name'])
                ->first(fn (AcademicSession $session): bool => mb_substr($session->name, 0, 20) === $details['academic_year'])?->id;
        }

        return $details;
    }

    /** @return array<string, mixed> */
    private function detailRules(?Exam $exam = null): array
    {
        return [
            // A session that is over takes no new exams, but its own ones stay in it.
            'academic_session_id' => ['nullable', 'integer', Rule::exists('academic_sessions', 'id')->where('tenant_id', $this->tenant()->id)
                ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $exam->academic_session_id ?? 0))],
            'marks_due_on' => ['nullable', 'date'],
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
            'academicYear' => $exam->academicSession->name ?? $exam->academic_year ?: $exam->session,
            'academicSessionId' => $exam->academic_session_id,
            'sections' => $exam->sections->map(fn (StudentSection $section): array => ['id' => $section->id, 'name' => $section->name])->values(),
            'marksDueOn' => $exam->marks_due_on?->toDateString(),
            'hall' => $exam->hall,
            'status' => $exam->cancelled_at !== null ? 'cancelled' : ($exam->is_published ? 'published' : 'draft'),
        ];
    }

    /**
     * What the marks grid needs to know about one student.
     *
     * @param  array<int, int>  $subjectIds
     * @return array{marks: object, skips: list<int>, locked: list<int>, attempts: object}
     */
    private function cells(MarkSheet $sheet, array $subjectIds, int $studentId): array
    {
        // Papers that only other sections write, and those of colleagues before the results are out.
        $shown = array_filter($subjectIds, fn (int $id): bool => $sheet->writes($id, $studentId) && $sheet->sees($id, $studentId));
        $marks = $attempts = $locked = [];
        foreach ($shown as $id) {
            $mark = $sheet->mark($id, $studentId);
            if ($mark !== null) {
                $marks[$id] = ['marks' => $mark['absent'] ? null : $mark['marks'], 'absent' => $mark['absent']];
            }
            if ($sheet->last($id, $studentId) > 0) {
                $attempts[$id] = $sheet->last($id, $studentId);
            }
            if (! $sheet->open($id, $studentId)) {
                $locked[] = $id;
            }
        }

        return ['marks' => (object) $marks, 'skips' => array_values(array_diff($subjectIds, $shown)), 'locked' => $locked, 'attempts' => (object) $attempts];
    }

    /**
     * The papers a teacher enters the marks of, with how far each is.
     *
     * @return list<array{name: string, state: array<string, mixed>}>
     */
    private function ownPapers(MarkSheet $sheet): array
    {
        return array_values($sheet->visiblePapers()
            ->map(fn (array $paper): array => ['name' => $paper['name'], 'state' => $sheet->state($paper['subject_id'])])
            ->filter(fn (array $paper): bool => $paper['state']['mine'])->all());
    }

    /** @return array<int, list<string>> The names of those who enter the marks, by subject. */
    private function teacherNames(MarkSheet $sheet): array
    {
        $ids = [];
        foreach ($sheet->papers as $paper) {
            $ids[$paper['subject_id']] = array_values(array_unique(array_merge([], ...array_map(
                fn (int $studentId): array => $sheet->teachersOf($paper['subject_id'], $studentId), $sheet->writers($paper['subject_id'])))));
        }
        $names = User::query()->whereIn('id', array_merge([], ...array_values($ids)))->pluck('name', 'id');

        return array_map(fn (array $own): array => array_values(array_filter(array_map(fn (int $id): ?string => $names[$id] ?? null, $own))), $ids);
    }

    /**
     * How each section did, when the exam reaches more than one.
     *
     * @param  \Illuminate\Database\Eloquent\Collection<int, Student>  $students
     * @param  Collection<int, array<string, mixed>>  $standings
     * @return list<array<string, mixed>>
     */
    private function sectionResults(Exam $exam, Collection $students, Collection $standings): array
    {
        $names = StudentSection::query()->where('class_id', $exam->class_id)->whereIn('id', $students->pluck('section_id')->filter()->unique())
            ->orderBy('sort_order')->orderBy('name')->pluck('name', 'id');
        if ($names->count() < 2) {
            return [];
        }
        $sectionOf = $students->pluck('section_id', 'id');

        return array_values($names->map(function (string $name, int $id) use ($standings, $sectionOf): array {
            $own = $standings->filter(fn (array $row): bool => (int) ($sectionOf[$row['student_id']] ?? 0) === $id);
            $whole = $own->where('missing', []);

            return [
                'id' => $id,
                'name' => $name,
                'students' => $own->count(),
                'passed' => $own->where('passed', true)->count(),
                'incomplete' => $own->count() - $whole->count(),
                'average' => $whole->isEmpty() ? null : round((float) $whole->avg('percentage'), 1),
                'highest' => $whole->isEmpty() ? null : (float) $whole->max('percentage'),
            ];
        })->all());
    }

    /** @return array{kind: string, subject: string, search: string} */
    private function historyFilters(Request $request): array
    {
        $text = fn (string $key, int $max): string => is_scalar($request->query($key)) ? mb_substr(trim((string) $request->query($key)), 0, $max) : '';
        $kind = $text('history_kind', 10);
        $subject = $text('history_subject', 18);

        return [
            'kind' => in_array($kind, ['marks', 'exam'], true) ? $kind : '',
            'subject' => ctype_digit($subject) ? $subject : '',
            'search' => $text('search', 100),
        ];
    }

    /**
     * Everything that was done to the exam and its marks, the last first.
     *
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    private function history(Request $request, Exam $exam): LengthAwarePaginator
    {
        $filters = $this->historyFilters($request);
        $entries = ExamResultAudit::query()->where('exam_id', $exam->id)
            ->when($filters['kind'] === 'marks', fn (Builder $query) => $query->whereNotNull('student_id'))
            ->when($filters['kind'] === 'exam', fn (Builder $query) => $query->whereNull('student_id'))
            ->when($filters['subject'] !== '', fn (Builder $query) => $query->where('subject_id', $filters['subject']))
            ->when($filters['search'] !== '', fn (Builder $query) => $query->whereIn('student_id', Student::withTrashed()
                ->where(fn (Builder $student) => $student->where('name', 'like', '%'.addcslashes($filters['search'], '%_\\').'%')
                    ->orWhere('admission_number', 'like', '%'.addcslashes($filters['search'], '%_\\').'%'))->select('id')))
            ->latest('id')->paginate(30, pageName: 'history')
            ->appends(array_filter(['tab' => 'history', 'history_kind' => $filters['kind'], 'history_subject' => $filters['subject'], 'search' => $filters['search']]));

        /** @var LengthAwarePaginator<int, array<string, mixed>> $rows */
        $rows = $entries->setCollection($this->auditRows($exam, $entries->getCollection()));

        return $rows;
    }

    /**
     * All that ever happened to one mark: every change, each attempt a teacher
     * submitted, and the requests to correct it.
     *
     * @return array<string, mixed>|null
     */
    private function markHistory(Request $request, Exam $exam, MarkSheet $sheet): ?array
    {
        $asked = $request->query('mark');
        if (! is_string($asked) || preg_match('/^(\d{1,18})-(\d{1,18})$/', $asked, $ids) !== 1) {
            return null;
        }
        [$studentId, $subjectId] = [(int) $ids[1], (int) $ids[2]];
        abort_unless($sheet->isOffice() ? $sheet->has($studentId) : $sheet->mine($subjectId, $studentId), 403);
        $where = ['exam_id' => $exam->id, 'student_id' => $studentId, 'subject_id' => $subjectId];
        $attempts = ExamMarkAttempt::query()->where($where)->orderBy('attempt')->get();
        $people = User::query()->whereIn('id', $attempts->pluck('user_id')->merge($attempts->pluck('reopened_by'))->filter())->pluck('name', 'id');

        return [
            'key' => $asked,
            'student' => Student::withTrashed()->whereKey($studentId)->value('name'),
            'subject' => $sheet->papers->firstWhere('subject_id', $subjectId)['name'] ?? null,
            'attempts' => $attempts->map(fn (ExamMarkAttempt $attempt): array => [
                'number' => $attempt->attempt,
                'marks' => $attempt->is_absent ? null : $attempt->marks_obtained,
                'absent' => $attempt->is_absent,
                'by' => $people[$attempt->user_id] ?? null,
                'at' => $attempt->created_at?->toIso8601String(),
                'reopenedBy' => $attempt->reopened_at === null ? null : $people[$attempt->reopened_by] ?? '—',
            ])->values(),
            'changes' => $this->auditRows($exam, ExamResultAudit::query()->where($where)->latest('id')->limit(100)->get()),
            'rechecks' => ExamRecheck::query()->with(['requester:id,name', 'decider:id,name', 'corrector:id,name'])->where($where)->latest('id')->get()
                ->map(fn (ExamRecheck $recheck): array => $recheck->toRow())->values(),
        ];
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Collection<int, ExamResultAudit>  $entries
     * @return Collection<int, array<string, mixed>>
     */
    private function auditRows(Exam $exam, \Illuminate\Database\Eloquent\Collection $entries): Collection
    {
        $users = User::query()->whereIn('id', $entries->pluck('user_id')->filter())->pluck('name', 'id');
        $students = Student::withTrashed()->whereIn('id', $entries->pluck('student_id')->filter())->pluck('name', 'id');
        $subjects = $this->results->papers($exam)->pluck('name', 'subject_id');

        /** @var Collection<int, array<string, mixed>> $rows */
        $rows = $entries->toBase()->map(fn (ExamResultAudit $entry): array => [
            'id' => $entry->id,
            'action' => $entry->action,
            'by' => $users[$entry->user_id] ?? null,
            'at' => $entry->created_at?->toIso8601String(),
            'reason' => $entry->reason,
            'student' => $students[$entry->student_id] ?? null,
            'subject' => $subjects[$entry->subject_id] ?? null,
            'old' => $this->auditedMarks($entry->getAttribute('old_value')),
            'new' => $this->auditedMarks($entry->getAttribute('new_value')),
            // For a paper that was submitted or opened again.
            'attempt' => $entry->getAttribute('new_value')['attempt'] ?? null,
            'students' => $entry->getAttribute('new_value')['students'] ?? null,
            'incomplete' => ($entry->getAttribute('new_value')['incomplete'] ?? 0) ?: null,
        ]);

        return $rows;
    }

    /** A mark, "absent", or null where there was none. */
    private function auditedMarks(mixed $value): int|string|null
    {
        if (! is_array($value) || ! isset($value['marks_obtained'])) {
            return null;
        }

        return ($value['is_absent'] ?? false) ? 'absent' : (int) $value['marks_obtained'];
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

    /**
     * Classes an exam can be set for, with what decides whether it makes sense.
     *
     * @param  Collection<int, MadrasaClass>  $classes
     * @return list<array{id: int, name: string, students: int, subjects: int, sections: list<array{id: int, name: string}>}>
     */
    private function creatableClasses(Collection $classes): array
    {
        if ($classes->isEmpty()) {
            return [];
        }

        $tenantId = $this->tenant()->id;
        $ids = $classes->pluck('id');
        $students = Student::query()->whereIn('class_id', $ids)->where('status', 'active')
            ->groupBy('class_id')->selectRaw('class_id, count(*) as total')->toBase()->pluck('total', 'class_id');
        // A subject belongs to its class, or is linked to it, and counts once.
        $own = DB::table('subjects')->where('tenant_id', $tenantId)->where('is_active', true)
            ->whereIn('class_id', $ids)->select('class_id', 'id as subject_id');
        $linked = DB::table('class_subject')->join('subjects', 'subjects.id', '=', 'class_subject.subject_id')
            ->where('class_subject.tenant_id', $tenantId)->where('subjects.is_active', true)
            ->whereIn('class_subject.class_id', $ids)->select('class_subject.class_id', 'subjects.id as subject_id');
        $subjects = $own->union($linked)->get()->countBy('class_id');
        $sections = $this->sectionsOf($ids->all());

        return array_values($classes->map(fn (MadrasaClass $class): array => [
            'id' => $class->id,
            'name' => $class->name,
            'students' => (int) ($students[$class->id] ?? 0),
            'subjects' => (int) ($subjects[$class->id] ?? 0),
            'sections' => $sections[$class->id] ?? [],
        ])->all());
    }

    /**
     * @param  Collection<int, MadrasaClass>  $classes
     * @return array{all: int, draft: int, published: int, cancelled: int}
     */
    private function counts(Collection $classes): array
    {
        $row = Exam::query()->whereIn('class_id', $classes->pluck('id'))
            ->selectRaw('count(*) as total')
            ->selectRaw('sum(case when cancelled_at is not null then 1 else 0 end) as cancelled')
            ->selectRaw('sum(case when is_published then 1 else 0 end) as published')
            ->toBase()->first();
        $all = (int) ($row->total ?? 0);
        $cancelled = (int) ($row->cancelled ?? 0);
        $published = (int) ($row->published ?? 0);

        return ['all' => $all, 'draft' => $all - $cancelled - $published, 'published' => $published, 'cancelled' => $cancelled];
    }

    /**
     * The next papers on the date sheets, today's included.
     *
     * @param  Collection<int, MadrasaClass>  $classes
     * @return list<array<string, mixed>>
     */
    private function comingPapers(Collection $classes): array
    {
        $names = $classes->pluck('name', 'id');
        $papers = ExamSubject::query()
            ->join('exams', 'exams.id', '=', 'exam_subjects.exam_id')
            ->whereIn('exams.class_id', $names->keys())
            ->whereNull('exams.cancelled_at')
            ->whereDate('exam_subjects.date', '>=', app(SessionClock::class)->today())
            ->orderBy('exam_subjects.date')->orderBy('exam_subjects.time')->orderBy('exam_subjects.id')
            ->limit(6)
            ->get(['exam_subjects.*', 'exams.class_id', 'exams.title', 'exams.hall as exam_hall']);

        return array_values(array_map(fn (ExamSubject $paper): array => [
            'id' => $paper->id,
            'examId' => $paper->exam_id,
            'exam' => $paper->getAttribute('title'),
            'subject' => $paper->subject,
            'className' => $names[$paper->getAttribute('class_id')] ?? null,
            'date' => $paper->date?->toDateString(),
            'time' => $paper->time === null ? null : substr($paper->time, 0, 5),
            'endsAt' => $paper->ends_at === null ? null : substr($paper->ends_at, 0, 5),
            'hall' => $paper->hall ?: $paper->getAttribute('exam_hall'),
        ], $papers->all()));
    }

    /**
     * Academic sessions to choose from, the current one first.
     *
     * @return list<array{id: int, name: string, current: bool}>
     */
    private function sessions(?Exam $exam = null): array
    {
        return array_values(AcademicSession::query()
            ->where(fn (Builder $query) => $query->where('is_active', true)->orWhere('id', $exam->academic_session_id ?? 0))
            ->orderByDesc('is_current')->orderByDesc('starts_at')->limit(20)->get(['id', 'name', 'is_current'])
            ->map(fn (AcademicSession $session): array => ['id' => $session->id, 'name' => $session->name, 'current' => (bool) $session->is_current])->all());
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

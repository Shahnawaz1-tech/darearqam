<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\ExamSubject;
use App\Models\MadrasaClass;
use App\Models\Subject;
use App\Services\Academics\AcademicOptions;
use App\Services\Academics\TeacherAssignments;
use App\Services\ExamResultService;
use App\Services\ExamTimetable;
use App\Support\StudentAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The papers of every exam on one page: the day, the hours, the hall and who watches. */
class ExamTimetableController extends Controller
{
    use ActsInMadrasa;

    private const WHEN = ['coming', 'past', 'all'];

    public function __construct(
        private readonly ExamResultService $results,
        private readonly ExamTimetable $timetable,
        private readonly TeacherAssignments $teachers,
    ) {}

    public function index(Request $request, AcademicOptions $options, StudentAccess $students): Response
    {
        Gate::authorize('create', Exam::class);
        $user = $this->user($request);
        $when = $this->text($request, 'when', 10);
        $filters = [
            'academic_session_id' => $this->number($request, 'academic_session_id'),
            'class_id' => $this->number($request, 'class_id'),
            'exam_id' => $this->number($request, 'exam_id'),
            'when' => in_array($when, self::WHEN, true) ? $when : 'coming',
        ];
        $classes = $options->classes($user);
        $classIds = array_column($filters['academic_session_id'] === '' ? $classes
            : array_filter($classes, fn (array $class): bool => in_array((int) $filters['academic_session_id'], $class['session_ids'], true)), 'id');
        $today = $this->today()->toDateString();
        $names = array_column($classes, 'name', 'id');

        $papers = ExamSubject::query()->with('supervisor:id,name')
            ->join('exams', 'exams.id', '=', 'exam_subjects.exam_id')
            ->whereNull('exams.cancelled_at')->whereNotNull('exam_subjects.date')->whereNotNull('exam_subjects.subject_id')
            ->whereIn('exams.class_id', $classIds)
            ->when($filters['class_id'] !== '', fn (Builder $query) => $query->where('exams.class_id', $filters['class_id']))
            ->when($filters['exam_id'] !== '', fn (Builder $query) => $query->where('exams.id', $filters['exam_id']))
            ->when($filters['when'] === 'coming', fn (Builder $query) => $query->whereDate('exam_subjects.date', '>=', $today))
            ->when($filters['when'] === 'past', fn (Builder $query) => $query->whereDate('exam_subjects.date', '<', $today))
            ->orderBy('exam_subjects.date', $filters['when'] === 'past' ? 'desc' : 'asc')->orderBy('exam_subjects.time')->orderBy('exam_subjects.id')
            ->paginate(30, ['exam_subjects.*', 'exams.class_id', 'exams.title', 'exams.hall as exam_hall', 'exams.is_published', 'exams.datesheet_announced_at'])
            ->withQueryString()->through(fn (ExamSubject $paper): array => [
                'id' => $paper->id,
                'exam_id' => $paper->exam_id,
                'exam' => $paper->getAttribute('title'),
                'class_id' => (int) $paper->getAttribute('class_id'),
                'class' => $names[(int) $paper->getAttribute('class_id')] ?? null,
                'subject_id' => $paper->subject_id,
                'subject' => $paper->subject,
                ...$this->times($paper),
                'exam_hall' => $paper->getAttribute('exam_hall'),
                'supervisor' => $paper->supervisor?->name,
                'open' => ! $paper->getAttribute('is_published'),
                'shown' => $paper->getAttribute('is_published') || $paper->getAttribute('datesheet_announced_at') !== null,
            ]);

        return Inertia::render('exams/timetable', [
            'papers' => $papers,
            'filters' => $filters,
            'today' => $today,
            'classes' => $classes,
            'academicSessions' => $options->sessions(),
            'exams' => $this->exams(array_column($classes, 'id'), $names),
            'teachers' => $this->teachers->options($students->branchLimit($user)),
        ]);
    }

    /** Puts a paper of an exam on the timetable. */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['exam_id' => ['required', 'integer'], 'subject_id' => ['required', 'integer']]);
        $exam = $this->open((int) $data['exam_id'], 'exam_id');

        DB::transaction(function () use ($request, $exam, $data): void {
            $this->timetable->lock();
            // The other papers of the exam are stored too: they may still wait for a day.
            $row = $this->results->savePapers($exam)->firstWhere('subject_id', (int) $data['subject_id']);
            $paper = $row === null ? null : ExamSubject::query()->find($row['id']);
            if ($paper === null) {
                throw ValidationException::withMessages(['subject_id' => __('Choose a subject of this exam.')]);
            }
            if ($paper->date !== null) {
                throw ValidationException::withMessages(['subject_id' => __('This paper already has a day. Change it in the list.')]);
            }
            $this->save($request, $exam, $paper);
        });

        return back()->with('success', __('Paper added to the timetable.'));
    }

    public function update(Request $request, ExamSubject $paper): RedirectResponse
    {
        $exam = $this->open($paper->exam_id);
        DB::transaction(function () use ($request, $exam, $paper): void {
            $this->timetable->lock();
            $this->save($request, $exam, $paper);
        });

        return back()->with('success', __('Exam timetable saved.'));
    }

    /** Takes the paper off the timetable. The paper and its marks stay with the exam. */
    public function destroy(ExamSubject $paper): RedirectResponse
    {
        $exam = $this->open($paper->exam_id);
        $paper->update(['date' => null, 'time' => null, 'ends_at' => null, 'hall' => null, 'supervisor_id' => null]);
        $this->timetable->moveStart($exam);

        return back()->with('success', __('Paper removed from the timetable.'));
    }

    private function save(Request $request, Exam $exam, ExamSubject $paper): void
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i', 'after:time'],
            'hall' => ['nullable', 'string', 'max:80'],
            'supervisor_id' => ['nullable', 'integer'],
        ]);
        $supervisor = isset($data['supervisor_id']) ? (int) $data['supervisor_id'] : null;
        $refusal = $supervisor === null || $supervisor === $paper->supervisor_id ? null : $this->teachers->refuse($supervisor, $exam->class?->branch_id);
        if ($refusal !== null) {
            throw ValidationException::withMessages(['supervisor_id' => $refusal]);
        }

        $paper->fill([...$data, 'hall' => $data['hall'] ?? null, 'supervisor_id' => $supervisor]);
        $this->timetable->refuseClash($exam, $paper);
        $paper->save();
        $this->timetable->moveStart($exam);
    }

    /** An exam whose papers this person may still move. */
    private function open(int $examId, ?string $field = null): Exam
    {
        $exam = Exam::query()->find($examId);
        if ($exam === null && $field !== null) {
            throw ValidationException::withMessages([$field => __('Choose an exam from the list.')]);
        }
        abort_if($exam === null, 404);
        Gate::authorize('update', $exam);
        $this->refuseIf($exam->cancelled_at !== null, __('This exam is cancelled.'));
        $this->refuseIf((bool) $exam->is_published, __('Unpublish the results before changing the date sheet.'));

        return $exam;
    }

    /**
     * Exams that can still be planned, with the papers that wait for a day.
     *
     * @param  list<int>  $classIds
     * @param  array<int, string>  $names
     * @return list<array<string, mixed>>
     */
    private function exams(array $classIds, array $names): array
    {
        $user = $this->user(request());
        $branches = MadrasaClass::query()->whereKey($classIds)->pluck('branch_id', 'id');
        $exams = Exam::query()->notCancelled()->where('is_published', false)->whereIn('class_id', $classIds)
            ->with('class')->orderByDesc('id')->limit(200)->get()->filter(fn (Exam $exam): bool => $user->can('update', $exam));
        $saved = ExamSubject::query()->whereIn('exam_id', $exams->modelKeys())->whereNotNull('subject_id')->orderBy('subject')->get()->groupBy('exam_id');
        $learned = Subject::idsByClass(array_values($exams->pluck('class_id')->unique()->all()));
        $subjects = Subject::query()->whereKey($learned->flatten()->unique())->orderBy('name')->pluck('name', 'id');

        return array_values($exams->map(fn (Exam $exam): array => [
            'id' => $exam->id,
            'title' => $exam->title,
            'class_id' => $exam->class_id,
            'class' => $names[$exam->class_id] ?? null,
            'branch_id' => $branches[$exam->class_id] ?? null,
            'hall' => $exam->hall,
            // An exam without papers of its own takes the subjects of its class.
            'waiting' => $saved->has($exam->id)
                ? array_values($saved[$exam->id]->whereNull('date')->map(fn (ExamSubject $paper): array => ['id' => (int) $paper->subject_id, 'name' => $paper->subject])->all())
                : array_values($subjects->only($learned->get($exam->class_id, []))->map(fn (string $name, int $id): array => ['id' => $id, 'name' => $name])->all()),
        ])->all());
    }

    /** @return array{date: string|null, time: string|null, ends_at: string|null, hall: string|null, supervisor_id: int|null} */
    private function times(ExamSubject $paper): array
    {
        return [
            'date' => $paper->date?->toDateString(),
            'time' => $paper->time === null ? null : substr($paper->time, 0, 5),
            'ends_at' => $paper->ends_at === null ? null : substr($paper->ends_at, 0, 5),
            'hall' => $paper->hall,
            'supervisor_id' => $paper->supervisor_id,
        ];
    }
}

<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Exam;
use App\Models\Homework;
use App\Models\HomeworkSubmission;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentSection;
use App\Models\Subject;
use App\Models\TimetableSlot;
use App\Models\User;
use App\Services\Attendance\Days;
use App\Services\Attendance\Rate;
use App\Support\ClassAccess;
use App\Support\StudentAccess;
use App\Support\TeacherClasses;
use App\Support\TeacherScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/** The classes of a teacher, and one of them with nothing else around it. */
class ClassController extends Controller
{
    use ActsInMadrasa;

    /** The tabs of the page of a class. */
    private const VIEWS = ['students', 'timetable', 'homework', 'exams'];

    /** Attendance of a student is told for this many days. */
    private const DAYS = 30;

    public function __construct(
        private readonly ClassAccess $access,
        private readonly StudentAccess $students,
        private readonly TeacherClasses $classes,
    ) {}

    public function index(Request $request, TeacherScope $teaching): Response
    {
        $user = $this->user($request);
        $cards = $this->classes->today($user);
        $ids = $cards->pluck('id');
        $limits = $this->access->sectionLimits($user);
        $sections = StudentSection::query()->whereIn('class_id', $ids)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'class_id'])
            ->filter(fn (StudentSection $section): bool => ! isset($limits[$section->class_id]) || in_array($section->id, $limits[$section->class_id], true))->groupBy('class_id');
        $lessons = $this->ownLessons($user)->whereIn('class_id', $ids)->with('subject:id,name,tenant_id')->get()->groupBy('class_id');
        $given = $teaching->lessons($user)->whereNotNull('subject')->groupBy('class');
        $subjects = Subject::query()->active()->where(fn (Builder $query) => $query->whereKey($given->flatten(1)->pluck('subject')->unique())
            ->orWhere(fn (Builder $own) => $own->where('teacher_id', $user->id)->whereIn('class_id', $ids)))->get(['id', 'name', 'class_id', 'teacher_id'])->keyBy('id');
        $headOf = MadrasaClass::query()->whereKey($ids)->where('class_teacher_id', $user->id)->pluck('id');

        return Inertia::render('teacher/classes', [
            'classes' => $cards->map(fn (array $class): array => [
                ...$class,
                'isClassTeacher' => $headOf->contains($class['id']),
                'sections' => $sections->get($class['id'], collect())->pluck('name')->values(),
                // What this teacher teaches there, by the subject list and by the timetable.
                'subjects' => $given->get($class['id'], collect())->map(fn (array $lesson): ?string => $subjects->get($lesson['subject'])?->name)->toBase()
                    ->merge($subjects->where('teacher_id', $user->id)->where('class_id', $class['id'])->pluck('name'))
                    ->filter()->unique()->sort()->values(),
                'weekLessons' => $lessons->get($class['id'], collect())->count(),
            ]),
            'date' => $this->today()->toDateString(),
        ]);
    }

    public function show(Request $request, int $class): Response
    {
        $user = $this->user($request);
        $madrasaClass = $this->access->query($user)->active()->findOrFail($class);
        $view = in_array($view = $this->text($request, 'view'), self::VIEWS, true) ? $view : self::VIEWS[0];
        $learning = $this->students->scopeStudents($user)->where('students.status', 'active')->where('students.class_id', $madrasaClass->id);
        $counts = $this->attendance($learning);
        $filters = $request->validate([
            'student_search' => ['nullable', 'string', 'max:100'],
            'section_id' => ['nullable', 'integer'],
        ]);
        $sectionChoices = $view !== 'students' ? collect() : StudentSection::query()
            ->where('class_id', $madrasaClass->id)->where('is_active', true)
            ->whereIn('id', (clone $learning)->whereNotNull('section_id')->select('section_id'))
            ->orderBy('name')->get(['id', 'name']);
        $studentPage = $view !== 'students' ? null : (clone $learning)
            ->when(($filters['student_search'] ?? '') !== '', fn (Builder $query) => $query
                ->where(fn (Builder $names) => $names->where('students.name', 'like', '%'.trim($filters['student_search']).'%')
                    ->orWhere('students.roll_number', 'like', '%'.trim($filters['student_search']).'%')))
            ->when(! empty($filters['section_id']), fn (Builder $query) => $query->where('students.section_id', $filters['section_id']))
            ->with('section:id,name,tenant_id')->orderBy('students.name')->orderBy('students.id')
            ->paginate(25, ['students.id', 'students.name', 'students.roll_number', 'students.section_id'], 'student_page')
            ->withQueryString();

        return Inertia::render('teacher/class', [
            'view' => $view,
            'class' => [
                ...$this->classes->today($user, $madrasaClass->id)->firstOrFail(),
                'isClassTeacher' => $madrasaClass->class_teacher_id === $user->id,
                'attendance' => Rate::here($this->sum($counts)),
                'weekLessons' => $this->ownLessons($user)->where('class_id', $madrasaClass->id)->count(),
                'toCheck' => HomeworkSubmission::query()
                    ->whereIn('homework_id', $this->access->scopeWork(Homework::query(), $user)
                        ->where('class_id', $madrasaClass->id)->select('homework.id'))
                    ->whereIn('student_id', (clone $learning)->select('students.id'))
                    ->whereIn('status', ['submitted', 'late'])->count(),
            ],
            'date' => $this->today()->toDateString(),
            // Only what the open tab shows.
            'studentPages' => $studentPage?->linkCollection()->values()->all(),
            'studentFilters' => ['search' => $filters['student_search'] ?? '', 'section' => (string) ($filters['section_id'] ?? ''), 'sections' => $sectionChoices],
            'students' => $studentPage === null ? null : $studentPage->getCollection()
                ->map(fn (Student $student): array => [
                    'id' => $student->id,
                    'name' => $student->name,
                    'number' => $student->roll_number,
                    'section' => $student->section?->name,
                    'attendance' => Rate::here($counts->get($student->id, [])),
                    'absent' => $counts->get($student->id, [])['absent'] ?? 0,
                ])->values(),
            'timetable' => $view === 'timetable' ? TimetableSlot::forClass($madrasaClass->id, $this->access->sectionLimits($user)[$madrasaClass->id] ?? null) : null,
            'homework' => $view !== 'homework' ? null : $this->homework($user, $madrasaClass->id, $learning)
                ->with(['section:id,name,tenant_id', 'subject:id,name,tenant_id'])->latest()->latest('id')->limit(20)->get()
                ->map(fn (Homework $item): array => [
                    'id' => $item->id,
                    'title' => $item->title,
                    'subject' => $item->subject?->name,
                    'section' => $item->section?->name,
                    'dueAt' => $item->due_at?->setTimezone($this->today()->timezone)->toDateString(),
                    'isPast' => $item->due_at !== null && $item->due_at->isPast(),
                    'waiting' => (int) $item->getAttribute('waiting'),
                    'handedIn' => (int) $item->getAttribute('handed_in'),
                ])->values(),
            'exams' => $view !== 'exams' ? null : Exam::query()->where('class_id', $madrasaClass->id)->notCancelled()->forSections($this->access->sectionLimits($user))
                ->orderByRaw('exam_date IS NULL DESC')->orderByDesc('exam_date')->orderByDesc('id')->limit(20)->get()
                ->map(fn (Exam $exam): array => [
                    'id' => $exam->id,
                    'title' => $exam->title,
                    'type' => $exam->type,
                    'date' => $exam->exam_date?->toDateString(),
                    'state' => match (true) {
                        (bool) $exam->is_published => 'published',
                        $exam->exam_date !== null && $exam->exam_date->toDateString() < $this->today()->toDateString() => 'waiting',
                        default => 'coming',
                    },
                ])->values(),
        ]);
    }

    /** @return Builder<TimetableSlot> */
    private function ownLessons(User $user): Builder
    {
        return TimetableSlot::query()->where('teacher_id', $user->id);
    }

    /**
     * The homework of a class with what its students handed in.
     *
     * @param  Builder<Student>  $learning
     * @return Builder<Homework>
     */
    private function homework(User $user, int $classId, Builder $learning): Builder
    {
        $of = fn (array $states) => fn (Builder $work) => $work->whereIn('status', $states)->whereIn('student_id', (clone $learning)->select('students.id'));

        return $this->access->scopeWork(Homework::query(), $user)->where('class_id', $classId)->withCount([
            'submissions as waiting' => $of(['submitted', 'late']),
            'submissions as handed_in' => $of(['submitted', 'late', 'graded']),
        ]);
    }

    /**
     * @param  Builder<Student>  $learning
     * @return Collection<int, non-empty-array<string, int>> Student => status => how often, lately.
     */
    private function attendance(Builder $learning): Collection
    {
        $today = $this->today();

        $rows = Days::between(Attendance::query(), 'date', $today->subDays(self::DAYS - 1)->toDateString(), $today->toDateString())
            ->whereIn('student_id', (clone $learning)->select('students.id'))
            ->toBase()->groupBy('student_id', 'status')->selectRaw('student_id, status, COUNT(*) as total')->get();
        $counts = [];
        foreach ($rows as $row) {
            $counts[(int) $row->student_id][(string) $row->status] = (int) $row->total;
        }

        return collect($counts);
    }

    /**
     * @param  Collection<int, non-empty-array<string, int>>  $counts
     * @return array<string, int>
     */
    private function sum(Collection $counts): array
    {
        $all = [];
        foreach ($counts as $one) {
            foreach ($one as $status => $total) {
                $all[$status] = ($all[$status] ?? 0) + $total;
            }
        }

        return $all;
    }
}

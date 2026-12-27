<?php

namespace App\Http\Controllers;

use App\Models\Homework;
use App\Models\HomeworkSubmission;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Support\ClassAccess;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** Homework set and checked by staff. Admins and teachers share these pages. */
class HomeworkController extends Controller
{
    public function __construct(
        private readonly ClassAccess $access,
        private readonly StudentAccess $students,
    ) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'class_id' => ['nullable', 'integer'],
            'section_id' => ['nullable', 'integer'],
            'subject_id' => ['nullable', 'integer'],
            'state' => ['nullable', Rule::in(['open', 'past'])],
        ]);
        $user = $request->user();
        $isTeacher = $this->access->isTeacher($user);

        $homework = $this->access->scopeWork(Homework::query(), $user)
            ->with(['class:id,name,tenant_id', 'section:id,name,tenant_id', 'subject:id,name,tenant_id', 'creator:id,name'])
            ->withCount([
                'submissions as waiting' => fn (Builder $query) => $query->whereIn('status', ['submitted', 'late']),
                'submissions as checked' => fn (Builder $query) => $query->where('status', 'graded'),
            ])
            ->when($filters['search'] ?? null, fn (Builder $query, string $search) => $query->where('title', 'like', '%'.$search.'%'))
            ->when($filters['class_id'] ?? null, fn (Builder $query, $classId) => $query->where('class_id', $classId))
            // What the whole class got is also for the section.
            ->when($filters['section_id'] ?? null, fn (Builder $query, $sectionId) => $query->where(fn (Builder $for) => $for->whereNull('section_id')->orWhere('section_id', $sectionId)))
            ->when($filters['subject_id'] ?? null, fn (Builder $query, $subjectId) => $query->where('subject_id', $subjectId))
            ->when($filters['state'] ?? null, fn (Builder $query, string $state) => $state === 'past'
                ? $query->where('due_at', '<', now())
                : $query->where(fn (Builder $open) => $open->whereNull('due_at')->orWhere('due_at', '>=', now())))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(15)->withQueryString();

        $sizes = $this->students->scopeStudents($user)->where('students.status', 'active')
            ->whereIn('students.class_id', $homework->getCollection()->pluck('class_id')->unique())
            ->groupBy('students.class_id', 'students.section_id')
            ->get(['students.class_id', 'students.section_id', DB::raw('COUNT(*) as total')]);

        return Inertia::render('homework/index', [
            'homework' => $homework->through(fn (Homework $item): array => [
                ...$this->header($item, $user, $isTeacher),
                'students' => (int) $sizes->where('class_id', $item->class_id)
                    ->when($item->section_id !== null, fn ($rows) => $rows->where('section_id', $item->section_id))
                    ->sum('total'),
                'waiting' => (int) $item->getAttribute('waiting'),
                'checked' => (int) $item->getAttribute('checked'),
            ]),
            'classes' => $this->access->options($user),
            'filters' => [
                'search' => $filters['search'] ?? '',
                'class_id' => isset($filters['class_id']) ? (string) $filters['class_id'] : '',
                'section_id' => isset($filters['section_id']) ? (string) $filters['section_id'] : '',
                'subject_id' => isset($filters['subject_id']) ? (string) $filters['subject_id'] : '',
                'state' => $filters['state'] ?? '',
            ],
            'today' => CarbonImmutable::now($this->timezone())->toDateString(),
            'base' => $this->base($request),
        ]);
    }

    public function show(Request $request, Homework $homework): Response
    {
        Gate::authorize('view', $homework);
        $submissions = $homework->submissions()->get()->keyBy('student_id');
        $base = $this->base($request);

        return Inertia::render('homework/show', [
            'homework' => $this->header($homework->load(['class', 'section', 'subject', 'creator:id,name']), $request->user(), $this->access->isTeacher($request->user())),
            'students' => $this->roster($homework, $request->user())->orderBy('students.name')->get()
                ->map(function (Student $student) use ($submissions, $request): array {
                    $work = $submissions->get($student->id);

                    return [
                        'id' => $student->id,
                        'name' => $student->name,
                        'number' => $student->admission_number ?: $student->roll_number,
                        'status' => $work->status ?? 'pending',
                        'submittedAt' => $work?->submitted_at?->toIso8601String(),
                        'text' => $work?->text,
                        'file' => $work?->file_path === null ? null : route(
                            $request->routeIs('teacher.*') ? 'teacher.homework-submissions.download' : 'admin.homework-submissions.download',
                            $work,
                            false,
                        ),
                        'marks' => $work?->marks,
                        'feedback' => $work?->feedback,
                    ];
                })->values(),
            'base' => $base,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $class = $this->access->query($request->user())->active()->find($request->integer('class_id'));
        if ($class === null) {
            throw ValidationException::withMessages(['class_id' => __('Choose a class from the list.')]);
        }

        $section = $request->validate([
            'section_id' => [
                isset($this->access->sectionLimits($request->user())[$class->id]) ? 'required' : 'nullable',
                'integer', Rule::in($this->access->sections($class->id, $request->user())->pluck('id')),
            ],
        ], ['section_id.required' => __('Choose your section.')])['section_id'] ?? null;

        $this->save(new Homework([
            'class_id' => $class->id,
            'section_id' => $section,
            'created_by' => $request->user()->id,
        ]), $request);

        return back()->with('success', __('Homework saved.'));
    }

    /** The class stays as it was: students may already have sent their work. */
    public function update(Request $request, Homework $homework): RedirectResponse
    {
        Gate::authorize('update', $homework);
        $this->save($homework, $request);

        return back()->with('success', __('Homework saved.'));
    }

    public function destroy(Homework $homework): RedirectResponse
    {
        Gate::authorize('delete', $homework);
        if ($homework->submissions()->exists()) {
            throw ValidationException::withMessages(['message' => __('Students have already sent work for this homework, so it cannot be deleted.')]);
        }

        $path = $homework->attachment_path;
        $homework->delete();
        $this->forget($path);

        return back()->with('success', __('Homework deleted.'));
    }

    /**
     * Mark work as checked, with or without marks. A student who did it on
     * paper has no submission, so one is made. Unchecking undoes it.
     */
    public function check(Request $request, Homework $homework): RedirectResponse
    {
        Gate::authorize('check', $homework);
        $rows = $request->validate([
            'students' => ['required', 'array', 'max:500'],
            'students.*.id' => ['required', 'integer', 'distinct'],
            'students.*.checked' => ['required', 'boolean'],
            'students.*.marks' => $homework->total_marks === null
                ? ['nullable', 'prohibited']
                : ['nullable', 'integer', 'min:0', 'max:'.$homework->total_marks],
            'students.*.feedback' => ['nullable', 'string', 'max:2000'],
        ])['students'];

        $allowed = $this->roster($homework, $request->user())->pluck('students.id')->map(fn ($id): int => (int) $id)->all();
        abort_unless(array_diff(array_map(fn (array $row): int => (int) $row['id'], $rows), $allowed) === [], 403);

        DB::transaction(function () use ($homework, $rows): void {
            foreach ($rows as $row) {
                $work = HomeworkSubmission::query()
                    ->where('homework_id', $homework->id)->where('student_id', $row['id'])->lockForUpdate()->first();

                if ((bool) $row['checked']) {
                    $work ??= new HomeworkSubmission(['homework_id' => $homework->id, 'student_id' => $row['id']]);
                    $work->fill(['status' => 'graded', 'marks' => $row['marks'] ?? null, 'feedback' => $row['feedback'] ?? null])->save();
                } elseif ($work?->status === 'graded') {
                    $this->uncheck($work, $homework);
                }
            }
        });

        return back()->with('success', __('Homework checked.'));
    }

    private function uncheck(HomeworkSubmission $work, Homework $homework): void
    {
        if ($work->submitted_at === null) {
            $work->delete();

            return;
        }

        $late = $homework->due_at !== null && $work->submitted_at->gt($homework->due_at);
        $work->update(['status' => $late ? 'late' : 'submitted', 'marks' => null, 'feedback' => null]);
    }

    private function save(Homework $homework, Request $request): void
    {
        $highest = $homework->exists ? (int) $homework->submissions()->max('marks') : 0;
        $data = $request->validate([
            'subject_id' => ['nullable', 'integer', $this->subjectRule($homework, $request->user())],
            'title' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:5000'],
            'due_date' => ['nullable', 'date_format:Y-m-d', ...($homework->exists ? [] : ['after_or_equal:'.CarbonImmutable::now($this->timezone())->toDateString()])],
            // Never below a mark that has already been given.
            'total_marks' => [$highest > 0 ? 'required' : 'nullable', 'integer', 'min:'.max(1, $highest), 'max:1000'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,docx', 'max:5120'],
            'remove_attachment' => ['sometimes', 'boolean'],
        ]);

        $old = $homework->attachment_path;
        $new = $request->hasFile('attachment')
            ? $request->file('attachment')->store('tenants/'.$this->tenant()->id.'/homework', 'private')
            : null;
        abort_if($new === false, 500);

        try {
            $homework->fill([
                'subject_id' => $data['subject_id'] ?? null,
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'due_at' => isset($data['due_date'])
                    ? CarbonImmutable::parse($data['due_date'], $this->timezone())->endOfDay()->setTimezone(config('app.timezone'))
                    : null,
                'total_marks' => $data['total_marks'] ?? null,
                'attachment_path' => $new ?? (($data['remove_attachment'] ?? false) ? null : $old),
            ])->save();
        } catch (Throwable $exception) {
            $this->forget($new);

            throw $exception;
        }

        if ($homework->attachment_path !== $old) {
            $this->forget($old);
        }
    }

    /** Taught to these students, and by this teacher. A subject that was saved before may stay. */
    private function subjectRule(Homework $homework, User $user): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($homework, $user): void {
            $subjectId = (int) $value;
            if ($homework->exists && $homework->subject_id === $subjectId) {
                return;
            }
            if (! $this->access->subjects($homework->class_id, $homework->section_id)->whereKey($subjectId)->exists()) {
                $fail(__('Choose a subject that these students learn.'));
            } elseif (! $this->access->mayTeach($user, $homework->class_id, $homework->section_id, $subjectId)) {
                $fail(__('Choose a subject that you teach there.'));
            }
        };
    }

    private function forget(?string $path): void
    {
        if ($path !== null && str_starts_with($path, 'tenants/'.$this->tenant()->id.'/homework/')) {
            Storage::disk('private')->delete($path);
        }
    }

    /** @return Builder<Student> */
    private function roster(Homework $homework, User $user): Builder
    {
        return $this->students->scopeStudents($user)
            ->where('students.class_id', $homework->class_id)
            ->where('students.status', 'active')
            ->when($homework->section_id !== null, fn (Builder $query) => $query->where('students.section_id', $homework->section_id));
    }

    /** @return array<string, mixed> */
    private function header(Homework $homework, User $user, bool $isTeacher): array
    {
        return [
            'id' => $homework->id,
            'title' => $homework->title,
            'description' => $homework->description,
            'classId' => $homework->class_id,
            'className' => $homework->class?->name,
            'sectionId' => $homework->section_id,
            'section' => $homework->section?->name,
            'subjectId' => $homework->subject_id,
            'subject' => $homework->subject?->name,
            'dueDate' => $homework->due_at?->setTimezone($this->timezone())->toDateString(),
            'past' => $homework->due_at !== null && $homework->due_at->isPast(),
            'totalMarks' => $homework->total_marks,
            'hasAttachment' => $homework->attachment_path !== null,
            'teacher' => $homework->creator?->name,
            'canChange' => ! $isTeacher || $homework->isBy($user),
        ];
    }

    private function timezone(): string
    {
        return $this->tenant()->timezone ?: 'Asia/Karachi';
    }

    private function base(Request $request): string
    {
        return $request->routeIs('teacher.*') ? '/teacher/homework' : '/admin/homework';
    }

    private function tenant(): Tenant
    {
        $tenant = app(TenantContext::class)->current();
        abort_unless($tenant instanceof Tenant, 403);

        return $tenant;
    }
}

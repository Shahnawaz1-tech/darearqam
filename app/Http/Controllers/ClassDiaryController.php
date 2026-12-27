<?php

namespace App\Http\Controllers;

use App\Models\ClassDiary;
use App\Models\MadrasaClass;
use App\Models\User;
use App\Support\ClassAccess;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Teachers note what they taught a class each day; families can read it. */
class ClassDiaryController extends Controller
{
    public function __construct(
        private readonly ClassAccess $classes,
        private readonly TenantContext $context,
    ) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'class_id' => ['nullable', 'integer'],
            'section_id' => ['nullable', 'integer'],
            'subject_id' => ['nullable', 'integer'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $user = $request->user();

        return Inertia::render('diary/index', [
            'entries' => $this->classes->scopeWork(ClassDiary::query(), $user)
                ->with(['class:id,name,tenant_id', 'section:id,name,tenant_id', 'subject:id,name,tenant_id', 'teacher:id,name'])
                ->when($filters['class_id'] ?? null, fn (Builder $query, $classId) => $query->where('class_id', $classId))
                // What is for the whole class is also for the section.
                ->when($filters['section_id'] ?? null, fn (Builder $query, $sectionId) => $query->where(fn (Builder $for) => $for->whereNull('section_id')->orWhere('section_id', $sectionId)))
                ->when($filters['subject_id'] ?? null, fn (Builder $query, $subjectId) => $query->where('subject_id', $subjectId))
                ->when($filters['date'] ?? null, fn (Builder $query, string $date) => $query->whereDate('date', $date))
                ->orderByDesc('date')->orderByDesc('id')
                ->paginate(20)->withQueryString()
                ->through(fn (ClassDiary $entry): array => [
                    'id' => $entry->id,
                    'classId' => $entry->class_id,
                    'className' => $entry->class?->name,
                    'sectionId' => $entry->section_id,
                    'section' => $entry->section?->name,
                    'subjectId' => $entry->subject_id,
                    'subject' => $entry->subject?->name,
                    'teacher' => $entry->teacher?->name,
                    'date' => $entry->date->toDateString(),
                    'topic' => $entry->topic,
                    'classwork' => $entry->classwork,
                    'homework' => $entry->homework_note,
                    'canChange' => $this->mayChange($user, $entry),
                ]),
            'classes' => $this->classes->options($user),
            'filters' => [
                'class_id' => isset($filters['class_id']) ? (string) $filters['class_id'] : '',
                'section_id' => isset($filters['section_id']) ? (string) $filters['section_id'] : '',
                'subject_id' => isset($filters['subject_id']) ? (string) $filters['subject_id'] : '',
                'date' => $filters['date'] ?? '',
            ],
            'today' => $this->context->today()->toDateString(),
            'base' => $request->routeIs('teacher.*') ? '/teacher/class-diary' : '/admin/class-diary',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->save($request, new ClassDiary(['teacher_id' => $request->user()->id]));

        return back()->with('success', __('Class diary saved.'));
    }

    public function update(Request $request, ClassDiary $entry): RedirectResponse
    {
        $this->authorizeEntry($request, $entry);
        $this->save($request, $entry);

        return back()->with('success', __('Class diary saved.'));
    }

    public function destroy(Request $request, ClassDiary $entry): RedirectResponse
    {
        $this->authorizeEntry($request, $entry);
        $entry->delete();

        return back()->with('success', __('Class diary entry deleted.'));
    }

    private function save(Request $request, ClassDiary $entry): void
    {
        $user = $request->user();
        $classId = (int) $request->validate(['class_id' => ['required', 'integer']])['class_id'];
        abort_unless($this->classes->allows($user, $classId), 403);

        $sameClass = $entry->exists && $entry->class_id === $classId;
        $sectionId = $request->validate([
            'section_id' => [
                isset($this->classes->sectionLimits($user)[$classId]) ? 'required' : 'nullable', 'integer',
                Rule::in($this->classes->sections($classId, $user)->pluck('id')->when($sameClass, fn ($ids) => $ids->push($entry->section_id))),
            ],
        ], ['section_id.required' => __('Choose your section.')])['section_id'] ?? null;
        $sectionId = $sectionId === null ? null : (int) $sectionId;

        $data = $request->validate([
            'subject_id' => ['nullable', 'integer', function (string $attribute, mixed $value, callable $fail) use ($user, $entry, $classId, $sectionId, $sameClass): void {
                if ($sameClass && $entry->subject_id === (int) $value) {
                    return;
                }
                if (! $this->classes->subjects($classId, $sectionId)->whereKey((int) $value)->exists()) {
                    $fail(__('Choose a subject that these students learn.'));
                } elseif (! $this->classes->mayTeach($user, $classId, $sectionId, (int) $value)) {
                    $fail(__('Choose a subject that you teach there.'));
                }
            }],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$this->context->today()->toDateString()],
            'topic' => ['nullable', 'required_without_all:classwork,homework_note', 'string', 'max:200'],
            'classwork' => ['nullable', 'string', 'max:2000'],
            'homework_note' => ['nullable', 'string', 'max:2000'],
        ], ['topic.required_without_all' => __('Write what was taught, the classwork or the homework.')]);
        $entry->fill([
            'subject_id' => null, 'topic' => null, 'classwork' => null, 'homework_note' => null,
            ...$data, 'class_id' => $classId, 'section_id' => $sectionId,
        ]);

        DB::transaction(function () use ($entry): void {
            // Two saves at once must not write the same lesson twice.
            MadrasaClass::query()->whereKey($entry->class_id)->lockForUpdate()->first();
            // One entry for each teacher, class, section, subject and day.
            $taken = ClassDiary::query()->where('class_id', $entry->class_id)->where('teacher_id', $entry->teacher_id)
                ->where('section_id', $entry->section_id)->where('subject_id', $entry->subject_id)->whereDate('date', $entry->date->toDateString())
                ->when($entry->exists, fn (Builder $query) => $query->whereKeyNot($entry->id))
                ->exists();
            if ($taken) {
                throw ValidationException::withMessages(['date' => __('The diary of this lesson is already written for this day. Change that entry instead.')]);
            }
            $entry->save();
        });
    }

    private function authorizeEntry(Request $request, ClassDiary $entry): void
    {
        abort_unless($this->mayChange($request->user(), $entry), 403);
        abort_unless($this->classes->scopeWork(ClassDiary::query()->whereKey($entry->id), $request->user())->exists(), 403);
    }

    /** A teacher changes only their own entries; admins may correct any. */
    private function mayChange(User $user, ClassDiary $entry): bool
    {
        return $entry->teacher_id === $user->id || $user->isMadrasaAdmin() || $user->isBranchAdmin();
    }
}

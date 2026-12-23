<?php

namespace App\Http\Controllers;

use App\Models\ClassDiary;
use App\Models\User;
use App\Support\ClassAccess;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $user = $request->user();

        return Inertia::render('diary/index', [
            'entries' => ClassDiary::query()->with(['class:id,name,tenant_id', 'teacher:id,name'])
                ->whereIn('class_id', $this->classes->query($user)->select('classes.id'))
                ->when($filters['class_id'] ?? null, fn (Builder $query, $classId) => $query->where('class_id', $classId))
                ->when($filters['date'] ?? null, fn (Builder $query, string $date) => $query->whereDate('date', $date))
                ->orderByDesc('date')->orderByDesc('id')
                ->paginate(20)->withQueryString()
                ->through(fn (ClassDiary $entry): array => [
                    'id' => $entry->id,
                    'classId' => $entry->class_id,
                    'className' => $entry->class?->name,
                    'teacher' => $entry->teacher?->name,
                    'date' => $entry->date->toDateString(),
                    'topic' => $entry->topic,
                    'homework' => $entry->homework_note,
                    'canChange' => $this->mayChange($user, $entry),
                ]),
            'classes' => $this->classes->query($user)->active()->orderBy('name')->get(['id', 'name']),
            'filters' => [
                'class_id' => isset($filters['class_id']) ? (string) $filters['class_id'] : '',
                'date' => $filters['date'] ?? '',
            ],
            'today' => $this->context->today()->toDateString(),
            'base' => $request->routeIs('teacher.*') ? '/teacher/class-diary' : '/admin/class-diary',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, $request->user()->id);
        ClassDiary::query()->create([...$data, 'teacher_id' => $request->user()->id]);

        return back()->with('success', __('Class diary saved.'));
    }

    public function update(Request $request, ClassDiary $entry): RedirectResponse
    {
        $this->authorizeEntry($request, $entry);
        $data = $this->validated($request, $entry->teacher_id, $entry);
        $entry->update($data);

        return back()->with('success', __('Class diary saved.'));
    }

    public function destroy(Request $request, ClassDiary $entry): RedirectResponse
    {
        $this->authorizeEntry($request, $entry);
        $entry->delete();

        return back()->with('success', __('Class diary entry deleted.'));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, int $teacherId, ?ClassDiary $entry = null): array
    {
        $class = $request->validate(['class_id' => ['required', 'integer']]);
        abort_unless($this->classes->allows($request->user(), (int) $class['class_id']), 403);

        return $class + $request->validate([
            'date' => [
                'required', 'date_format:Y-m-d', 'before_or_equal:'.$this->context->today()->toDateString(),
                // One entry for each teacher, class and day.
                function (string $attribute, mixed $value, callable $fail) use ($request, $teacherId, $entry): void {
                    $taken = ClassDiary::query()->where('class_id', $request->integer('class_id'))->where('teacher_id', $teacherId)
                        ->whereDate('date', (string) $value)
                        ->when($entry !== null, fn (Builder $query) => $query->whereKeyNot($entry?->id))
                        ->exists();
                    if ($taken) {
                        $fail(__('The diary of this class is already written for this day. Change that entry instead.'));
                    }
                },
            ],
            'topic' => ['nullable', 'required_without:homework_note', 'string', 'max:200'],
            'homework_note' => ['nullable', 'string', 'max:2000'],
        ], ['topic.required_without' => __('Write what was taught, or the homework.')]);
    }

    private function authorizeEntry(Request $request, ClassDiary $entry): void
    {
        abort_unless($this->mayChange($request->user(), $entry), 403);
        abort_unless($this->classes->allows($request->user(), $entry->class_id), 403);
    }

    /** A teacher changes only their own entries; admins may correct any. */
    private function mayChange(User $user, ClassDiary $entry): bool
    {
        return $entry->teacher_id === $user->id || $user->isMadrasaAdmin() || $user->isBranchAdmin();
    }
}

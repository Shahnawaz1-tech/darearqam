<?php

namespace App\Http\Controllers;

use App\Models\ExamSubject;
use App\Models\MadrasaClass;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\TimetableSlot;
use App\Models\User;
use App\Services\Academics\AcademicOptions;
use App\Support\ClassAccess;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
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

/** The weekly timetable. Owner, admins and branch admins set it; teachers read their own. */
class TimetableController extends Controller
{
    /** Who can be put in front of a class. In a small madrasa that is often the owner. */
    private const TEACHING_ROLES = [
        Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN, Tenant::ROLE_BRANCH_ADMIN, Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER,
    ];

    public function __construct(private readonly ClassAccess $access, private readonly AcademicOptions $options) {}

    public function index(Request $request): Response
    {
        $all = $this->access->query($request->user())->active()->with('academicSessions:id')->orderBy('name')->get();
        $asked = $request->filled('class_id') ? $all->firstWhere('id', $request->integer('class_id')) : null;
        abort_if($asked === null && $request->filled('class_id'), 404);
        // Next year's classes carry the same names, so the session comes first: the asked one, that of the class, or the current one.
        $sessions = $this->options->sessions();
        $sessionId = match (true) {
            $request->has('academic_session_id') => $request->integer('academic_session_id') ?: null,
            $asked !== null => $this->options->sessionIds($asked)[0] ?? null,
            default => $sessions->firstWhere('is_current', true)['id'] ?? null,
        };
        $classes = $sessionId === null ? $all : $all->filter(fn (MadrasaClass $class): bool => in_array($sessionId, $this->options->sessionIds($class), true));
        if ($classes->isEmpty() && ! $request->has('academic_session_id')) {
            [$sessionId, $classes] = [null, $all];
        }
        $class = $asked ?? $classes->first();
        $sections = $class === null ? collect() : $this->access->sections($class->id)->get(['id', 'name']);
        $sectionId = $sections->firstWhere('id', $request->integer('section_id'))?->id;
        $learning = $class === null ? [] : Subject::sectionsByClass([$class->id])[$class->id] ?? [];

        return Inertia::render('timetable/index', [
            'classes' => $all->map(fn (MadrasaClass $item): array => [
                'id' => $item->id, 'name' => $item->name, 'session_ids' => $this->options->sessionIds($item), 'other_session' => $this->options->otherSession($item),
            ])->values(),
            'academicSessions' => $sessions,
            'sessionId' => $sessionId,
            'classId' => $class?->id,
            'sectionId' => $sectionId,
            'slots' => $class === null ? [] : $this->slots(TimetableSlot::query()->where('class_id', $class->id)
                ->when($sectionId !== null, fn (Builder $query) => $query->where(fn (Builder $own) => $own->whereNull('section_id')->orWhere('section_id', $sectionId)))),
            'sections' => $sections,
            // "sections": which of them learn the subject, or null for all.
            'subjects' => $class === null ? [] : $this->access->subjects($class->id)->with('sectionLinks:id,subject_id,section_id,teacher_id')->get(['id', 'name', 'teacher_id'])
                ->map(fn (Subject $subject): array => [
                    'id' => $subject->id, 'name' => $subject->name, 'teacher_id' => $subject->teacher_id, 'sections' => $learning[$subject->id] ?? null,
                    'section_teachers' => (object) $subject->sectionLinks->whereNotNull('teacher_id')->pluck('teacher_id', 'section_id')->all(),
                ]),
            'teachers' => $class === null ? [] : $this->teachers($class)->values(),
            'duties' => [],
            'canManage' => true,
            // A branch admin plans the week, but the office adds classes and subjects.
            'canSetUp' => Gate::allows('create', MadrasaClass::class),
        ]);
    }

    /** A teacher's own periods in every class. */
    public function mine(Request $request): Response
    {
        $today = app(TenantContext::class)->today()->toDateString();

        return Inertia::render('timetable/index', [
            'classes' => [],
            'academicSessions' => [],
            'sessionId' => null,
            'classId' => null,
            'sectionId' => null,
            // The papers this teacher watches over.
            'duties' => ExamSubject::query()->join('exams', 'exams.id', '=', 'exam_subjects.exam_id')->join('classes', 'classes.id', '=', 'exams.class_id')
                ->where('exam_subjects.supervisor_id', $request->user()->id)->whereNull('exams.cancelled_at')->whereDate('exam_subjects.date', '>=', $today)
                ->orderBy('exam_subjects.date')->orderBy('exam_subjects.time')->limit(20)
                ->get(['exam_subjects.*', 'exams.title', 'exams.hall as exam_hall', 'classes.name as class_name'])
                ->map(fn (ExamSubject $paper): array => [
                    'id' => $paper->id, 'exam' => $paper->getAttribute('title'), 'className' => $paper->getAttribute('class_name'), 'subject' => $paper->subject,
                    'date' => $paper->date?->toDateString(), 'time' => substr((string) $paper->time, 0, 5) ?: null, 'endsAt' => substr((string) $paper->ends_at, 0, 5) ?: null,
                    'hall' => $paper->hall ?: $paper->getAttribute('exam_hall'),
                ]),
            'slots' => $this->slots(TimetableSlot::query()
                ->where('teacher_id', $request->user()->id)
                ->whereHas('class', fn (Builder $class) => $class->where('is_active', true))),
            'sections' => [],
            'subjects' => [],
            'teachers' => [],
            'canManage' => false,
            'canSetUp' => false,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $weekdays = $request->validate([
            'weekdays' => ['required', 'array', 'min:1'],
            'weekdays.*' => ['integer', 'between:0,6', 'distinct'],
        ], ['weekdays.required' => __('Choose at least one day.')])['weekdays'];

        DB::transaction(function () use ($data, $weekdays): void {
            $this->lock();
            foreach ($weekdays as $weekday) {
                $slot = new TimetableSlot([...$data, 'weekday' => (int) $weekday]);
                $this->refuseClash($slot);
                $slot->save();
            }
        });

        return back()->with('success', __('Timetable saved.'));
    }

    public function update(Request $request, TimetableSlot $slot): RedirectResponse
    {
        abort_unless($this->access->allows($request->user(), $slot->class_id), 404);
        $data = $this->validated($request);
        $weekday = $request->validate(['weekday' => ['required', 'integer', 'between:0,6']])['weekday'];

        DB::transaction(function () use ($slot, $data, $weekday): void {
            $this->lock();
            $slot->fill([...$data, 'weekday' => (int) $weekday]);
            $this->refuseClash($slot);
            $slot->save();
        });

        return back()->with('success', __('Timetable saved.'));
    }

    public function destroy(Request $request, TimetableSlot $slot): RedirectResponse
    {
        abort_unless($this->access->allows($request->user(), $slot->class_id), 404);
        $slot->delete();

        return back()->with('success', __('Period removed.'));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $class = $this->access->query($request->user())->active()->find($request->integer('class_id'));
        if ($class === null) {
            throw ValidationException::withMessages(['class_id' => __('Choose a class from the list.')]);
        }

        $data = $request->validate([
            'section_id' => ['nullable', 'integer', Rule::in($this->access->sections($class->id)->pluck('id'))],
            'subject_id' => ['required', 'integer', Rule::in($this->access->subjects($class->id)->pluck('id'))],
            'teacher_id' => ['nullable', 'integer', Rule::in($this->teachers($class)->pluck('id'))],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i', 'after:starts_at'],
            'room' => ['nullable', 'string', 'max:60'],
            'live_url' => ['nullable', 'url:http,https', 'max:2048'],
        ]);
        $sections = Subject::sectionsByClass([$class->id])[$class->id][(int) $data['subject_id']] ?? null;
        if ($sections !== null && ! in_array((int) ($data['section_id'] ?? 0), $sections, true)) {
            throw ValidationException::withMessages(['section_id' => __('Only some sections learn this subject. Choose one of them.')]);
        }

        return [
            'class_id' => $class->id,
            'section_id' => $data['section_id'] ?? null,
            'subject_id' => $data['subject_id'],
            'teacher_id' => $data['teacher_id'] ?? null,
            'starts_at' => $data['starts_at'].':00',
            'ends_at' => $data['ends_at'].':00',
            'room' => $data['room'] ?? null,
            'live_url' => $data['live_url'] ?? null,
        ];
    }

    /** One change at a time per madrasa, so two people cannot save clashing periods together. */
    private function lock(): void
    {
        Tenant::query()->whereKey(app(TenantContext::class)->current()?->getKey())->lockForUpdate()->first();
    }

    /** A class, and a teacher, can only be in one place at a time. */
    private function refuseClash(TimetableSlot $slot): void
    {
        $overlapping = fn (): Builder => TimetableSlot::query()
            ->when($slot->exists, fn (Builder $query) => $query->whereKeyNot($slot->id))
            ->where('weekday', $slot->weekday)
            ->where('starts_at', '<', $slot->ends_at)
            ->where('ends_at', '>', $slot->starts_at);
        $when = [
            'day' => CarbonImmutable::parse('2024-01-07')->addDays($slot->weekday)->settings(['locale' => app()->getLocale()])->dayName,
            'time' => substr($slot->starts_at, 0, 5),
        ];

        // Whole-class periods clash with every section, a section only with itself.
        $classBusy = $overlapping()->where('class_id', $slot->class_id)
            ->when($slot->section_id !== null, fn (Builder $query) => $query
                ->where(fn (Builder $section) => $section->whereNull('section_id')->orWhere('section_id', $slot->section_id)))
            ->exists();
        if ($classBusy) {
            throw ValidationException::withMessages(['starts_at' => __('This class already has a period on :day at :time.', $when)]);
        }

        $teacherBusy = $slot->teacher_id !== null && $overlapping()->where('teacher_id', $slot->teacher_id)
            ->with('class.academicSessions:id')->whereHas('class', fn (Builder $class) => $class->where('is_active', true))
            ->get()->contains(fn (TimetableSlot $other): bool => $other->class !== null && $slot->class !== null && $this->sameYear($slot->class, $other->class));
        if ($teacherBusy) {
            throw ValidationException::withMessages(['teacher_id' => __('This teacher already has a class on :day at :time.', $when)]);
        }
    }

    /** Next year's timetable is made while this year's still runs. A class without a session may be taught in any. */
    private function sameYear(MadrasaClass $one, MadrasaClass $two): bool
    {
        [$first, $second] = [$this->options->sessionIds($one), $this->options->sessionIds($two)];

        return $first === [] || $second === [] || array_intersect($first, $second) !== [];
    }

    /**
     * People who can teach this class: those of its branch, or of no branch.
     *
     * @return Collection<int, array{id: int, name: string}>
     */
    private function teachers(MadrasaClass $class): Collection
    {
        return User::query()
            ->join('tenant_user', 'tenant_user.user_id', '=', 'users.id')
            ->where('tenant_user.tenant_id', $class->tenant_id)
            ->whereIn('tenant_user.role', self::TEACHING_ROLES)
            ->where(fn ($query) => $query->whereNull('tenant_user.branch_id')->orWhere('tenant_user.branch_id', $class->branch_id))
            ->orderBy('users.name')
            ->get(['users.id', 'users.name'])
            ->map(fn (User $user): array => ['id' => (int) $user->id, 'name' => $user->name])
            ->toBase();
    }

    /**
     * @param  Builder<TimetableSlot>  $query
     * @return list<array<string, mixed>>
     */
    private function slots(Builder $query): array
    {
        return array_values($query
            ->with(['class:id,name,tenant_id', 'section:id,name,tenant_id', 'subject:id,name,tenant_id', 'course:id,title,tenant_id', 'teacher:id,name'])
            ->orderBy('weekday')->orderBy('starts_at')->get()
            ->map(fn (TimetableSlot $slot): array => [
                'id' => $slot->id,
                'weekday' => $slot->weekday,
                'startsAt' => substr($slot->starts_at, 0, 5),
                'endsAt' => substr($slot->ends_at, 0, 5),
                'classId' => $slot->class_id,
                'className' => $slot->class?->name,
                'sectionId' => $slot->section_id,
                'section' => $slot->section?->name,
                'subjectId' => $slot->subject_id,
                'subject' => $slot->subject->name ?? $slot->course?->title,
                'teacherId' => $slot->teacher_id,
                'teacher' => $slot->teacher?->name,
                'room' => $slot->room,
                'liveUrl' => $slot->live_url,
            ])->all());
    }
}

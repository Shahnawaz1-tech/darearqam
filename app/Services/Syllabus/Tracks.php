<?php

namespace App\Services\Syllabus;

use App\Models\StudentSection;
use App\Models\Subject;
use App\Models\SyllabusAssignment;
use App\Models\Tenant;
use App\Models\User;
use App\Support\ClassAccess;
use App\Support\StudentAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The lines of progress a person may see. Every page, report and save starts
 * here, so one place decides what is reachable.
 */
class Tracks
{
    public function __construct(
        private readonly ClassAccess $classes,
        private readonly StudentAccess $students,
        private readonly TeachingRights $rights,
        private readonly SyllabusSettings $settings,
    ) {}

    /**
     * @param  array{session?: int|string|null, department?: int|string|null, branch?: int|string|null, class?: int|string|null, section?: int|string|null, subject?: int|string|null, teacher?: int|string|null, program?: string|null, syllabus?: int|string|null, ended?: bool}  $filters
     * @return Collection<string, Track>
     */
    public function for(User $user, array $filters = []): Collection
    {
        $tracks = $this->expand($this->visible($user), $filters);

        return $this->narrow($this->rights->isTeacher($user) ? $this->ownOnly($user, $tracks) : $tracks, $filters);
    }

    /**
     * The same filters on tracks that are already here.
     *
     * @param  Collection<string, Track>  $tracks
     * @param  array<string, mixed>  $filters
     * @return Collection<string, Track>
     */
    public function narrow(Collection $tracks, array $filters): Collection
    {
        $id = fn (string $key): ?int => is_numeric($filters[$key] ?? null) ? (int) $filters[$key] : null;
        $wanted = array_filter(['class' => $id('class'), 'section' => $id('section'), 'department' => $id('department'), 'branch' => $id('branch')], fn (?int $value): bool => $value !== null);
        $tracks = $tracks->filter(fn (Track $track): bool => array_intersect_key([
            'class' => $track->assignment->class_id, 'section' => $track->section?->id, 'department' => $track->assignment->class->department_id, 'branch' => $track->branchId(),
        ], $wanted) === $wanted);
        if ($id('subject') !== null) {
            // Classes keep their own subject records; the same name is the same subject.
            $chosen = $tracks->first(fn (Track $track): bool => $track->assignment->subject_id === $id('subject'));
            $tracks = $chosen === null ? collect() : $tracks->filter(fn (Track $track): bool => SyllabusFigures::subjectKey($track) === SyllabusFigures::subjectKey($chosen));
        }
        if ($id('teacher') !== null) {
            $teachers = $this->rights->teachers($tracks);
            $tracks = $tracks->filter(fn (Track $track, string $key): bool => in_array($id('teacher'), $teachers[$key], true));
        }

        return $tracks;
    }

    /**
     * Without a person, for the alerts of the whole madrasa.
     *
     * @return Collection<string, Track>
     */
    public function all(): Collection
    {
        return $this->expand(SyllabusAssignment::query(), []);
    }

    /** One track the person may see, or a 404. The section must fit the assignment. */
    public function find(User $user, int $assignmentId, ?int $sectionId): Track
    {
        $track = $this->expand($this->visible($user)->whereKey($assignmentId), ['ended' => true])->get($assignmentId.':'.($sectionId ?? 0));
        abort_unless($track instanceof Track && ($this->isManager($user) || $this->isReader($user) || $this->ownOnly($user, collect([$track->key() => $track]))->isNotEmpty()), 404);

        return $track;
    }

    /** Whether the person may record and plan lessons of this track. */
    public function mayRecord(User $user, Track $track): bool
    {
        return $this->isManager($user)
            || ($this->rights->isTeacher($user) && in_array($user->id, $this->rights->teachers(collect([$track->key() => $track]))[$track->key()], true));
    }

    /** Owner, admins, and a branch admin for the classes of the branch. */
    public function isManager(User $user): bool
    {
        return in_array($this->rights->role($user), [Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN, Tenant::ROLE_BRANCH_ADMIN], true);
    }

    /** A computer operator, where the madrasa lets them read. */
    public function isReader(User $user): bool
    {
        return $this->rights->role($user) === Tenant::ROLE_COMPUTER_OPERATOR && $this->settings->all()['operators_view'];
    }

    /** @return Builder<SyllabusAssignment> */
    private function visible(User $user): Builder
    {
        $query = SyllabusAssignment::query();
        if ($this->isReader($user)) {
            $branchId = $user->branch_id;

            return $branchId === null ? $query : $query->whereHas('class', fn (Builder $class) => $class->where('branch_id', $branchId));
        }

        return $query->whereIn('class_id', $this->classes->query($user)->select('classes.id'));
    }

    /**
     * Own subjects, and every subject of a class or section one leads.
     *
     * @param  Collection<string, Track>  $tracks
     * @return Collection<string, Track>
     */
    private function ownOnly(User $user, Collection $tracks): Collection
    {
        $teachers = $this->rights->teachers($tracks);

        return $tracks->filter(fn (Track $track, string $key): bool => in_array($user->id, $teachers[$key], true)
            || in_array($user->id, $this->rights->leads($track), true));
    }

    /**
     * @param  Builder<SyllabusAssignment>  $query
     * @param  array<string, mixed>  $filters
     * @return Collection<string, Track>
     */
    private function expand(Builder $query, array $filters): Collection
    {
        $id = fn (string $key): ?int => is_numeric($filters[$key] ?? null) ? (int) $filters[$key] : null;
        $program = is_string($filters['program'] ?? null) ? $filters['program'] : '';
        $assignments = $query
            ->when(! ($filters['ended'] ?? false), fn (Builder $q) => $q->where('status', 'active'))
            ->when($id('session'), fn (Builder $q, int $value) => $q->where('academic_session_id', $value))
            ->when($id('syllabus'), fn (Builder $q, int $value) => $q->where('syllabus_id', $value))
            ->when($program !== '', fn (Builder $q) => $q->whereHas('syllabus', fn (Builder $syllabus) => $syllabus->where('program', $program)))
            ->with([
                'syllabus.ownProgram', 'version', 'session', 'subject.teacher:id,name', 'section',
                // The history also covers sections that are no longer in use.
                'class.department', 'class.sections' => fn ($sections) => $sections->when(! ($filters['ended'] ?? false), fn ($q) => $q->where('is_active', true))->orderBy('sort_order')->orderBy('name'),
            ])->get();

        // A section with its own syllabus is not also counted under the syllabus of the class.
        $separate = SyllabusAssignment::query()->where('status', 'active')->whereNotNull('section_id')
            ->whereIn('class_id', $assignments->pluck('class_id')->unique())->toBase()->get(['academic_session_id', 'class_id', 'section_id', 'subject_id'])
            ->map(fn (object $row): string => SyllabusAssignment::liveKey((int) $row->academic_session_id, (int) $row->class_id, (int) $row->section_id, (int) $row->subject_id))->flip();

        $limits = Subject::sectionsByClass($assignments->where('by_section', true)->pluck('class_id')->unique()->all());

        $tracks = $assignments->flatMap(function (SyllabusAssignment $assignment) use ($separate, $limits): array {
            if ($assignment->section_id !== null || ! $assignment->by_section) {
                return [new Track($assignment, $assignment->section)];
            }

            // Null: every section learns the subject.
            $learn = $limits[$assignment->class_id][$assignment->subject_id] ?? null;

            return $assignment->class->sections
                ->filter(fn (StudentSection $section): bool => $learn === null || in_array($section->id, $learn, true))
                ->reject(fn (StudentSection $section): bool => $separate->has(SyllabusAssignment::liveKey($assignment->academic_session_id, $assignment->class_id, $section->id, $assignment->subject_id)))
                ->map(fn (StudentSection $section): Track => new Track($assignment, $section))->all();
        })->keyBy(fn (Track $track): string => $track->key());

        return $tracks->sortBy([
            fn (Track $a, Track $b): int => [$a->assignment->class->sort_order, $a->className(), $a->assignment->class_id, $a->section->sort_order ?? 0, $a->section->name ?? '', $a->assignment->subject->sort_order, $a->assignment->subject->name]
                <=> [$b->assignment->class->sort_order, $b->className(), $b->assignment->class_id, $b->section->sort_order ?? 0, $b->section->name ?? '', $b->assignment->subject->sort_order, $b->assignment->subject->name],
        ]);
    }

    /** The branch a branch admin is limited to; null for the whole madrasa. */
    public function branchLimit(User $user): ?int
    {
        return $this->students->branchLimit($user);
    }
}

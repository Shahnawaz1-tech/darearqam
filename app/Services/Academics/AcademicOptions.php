<?php

namespace App\Services\Academics;

use App\Models\AcademicSession;
use App\Models\AdmissionDepartment;
use App\Models\Branch;
use App\Models\MadrasaClass;
use App\Models\StudentSection;
use App\Models\User;
use App\Support\ClassAccess;
use App\Support\StudentAccess;
use Illuminate\Database\Eloquent\Collection as Records;
use Illuminate\Support\Collection;

/** What the filters and forms of the academic pages offer, always from the database. */
class AcademicOptions
{
    /** The kind of study of the departments every madrasa starts with, by code. */
    private const STUDY = ['HIFZ' => 'hifz', 'NAZRA' => 'nazra', 'TAJWEED' => 'tajweed', 'DARS_NIZAMI' => 'dars_e_nizami', 'SCHOOL' => 'modern'];

    /** @var Records<int, AcademicSession>|null */
    private ?Records $sessions = null;

    public function __construct(private readonly StudentAccess $access, private readonly ClassAccess $classes) {}

    /** @return Collection<int, array{id: int, name: string, is_current: bool, is_active: bool}> */
    public function sessions(): Collection
    {
        return $this->records()->map(fn (AcademicSession $session): array => [
            'id' => $session->id, 'name' => $session->name, 'is_current' => $session->is_current, 'is_active' => $session->is_active,
        ])->toBase();
    }

    /** Older classes know their session only by its name or code. */
    public function sessionNamed(?string $name): ?AcademicSession
    {
        return $name === null ? null : ($this->records()->firstWhere('code', $name) ?? $this->records()->firstWhere('name', $name));
    }

    public function session(int $id): ?AcademicSession
    {
        return $this->records()->firstWhere('id', $id);
    }

    public function currentSessionId(): ?int
    {
        return $this->records()->firstWhere('is_current', true)?->id;
    }

    /** @return list<int> The sessions of a class. Loads its extra sessions when they are not there yet. */
    public function sessionIds(MadrasaClass $class): array
    {
        return array_values(collect([$class->academic_session_id ?? $this->sessionNamed($class->session)?->id, ...$class->academicSessions->modelKeys()])
            ->filter()->map(intval(...))->unique()->all());
    }

    /** The session to name beside a class that is not of the current one: next year's classes carry the same names. */
    public function otherSession(MadrasaClass $class): ?string
    {
        $ids = $this->sessionIds($class);
        $current = $this->currentSessionId();

        return $ids === [] || $current === null || in_array($current, $ids, true) ? null : $this->session($ids[0])?->name;
    }

    /** The current session, or else the newest one. */
    public function defaultSession(): ?AcademicSession
    {
        return $this->records()->first();
    }

    /** @return Collection<int, array{id: int, name: string, is_active: bool}> */
    public function departments(): Collection
    {
        return AdmissionDepartment::query()->orderBy('sort_order')->orderBy('name')->get()
            ->map(fn (AdmissionDepartment $department): array => [
                'id' => $department->id, 'name' => $department->localName(), 'is_active' => (bool) $department->getAttribute('is_active'),
            ])->toBase();
    }

    /**
     * The departments, each with the kind of study a new class in it most likely
     * has: by its code, or else like most of its classes.
     *
     * @return Collection<int, array{id: int, name: string, is_active: bool, study: string|null}>
     */
    public function departmentsWithStudy(): Collection
    {
        $codes = AdmissionDepartment::query()->pluck('code', 'id');
        $usual = MadrasaClass::query()->whereNotNull('department_id')->selectRaw('department_id, type, count(*) as total')
            ->groupBy('department_id', 'type')->orderByDesc('total')->orderBy('type')->get()->groupBy('department_id');

        return $this->departments()->map(fn (array $department): array => [
            ...$department,
            'study' => self::STUDY[$codes[$department['id']] ?? ''] ?? $usual->get($department['id'])?->first()?->type,
        ]);
    }

    /** @return Collection<int, array{id: int, name: string}> A branch admin has nothing to choose. */
    public function branches(User $user): Collection
    {
        return $this->access->branchLimit($user) !== null
            ? collect()
            : Branch::query()->orderBy('name')->get(['id', 'name'])->map(fn (Branch $branch): array => ['id' => (int) $branch->id, 'name' => (string) $branch->name])->toBase();
    }

    /**
     * The classes the user may work in, with what the next lists depend on.
     *
     * @return list<array{id: int, name: string, session_ids: list<int>, other_session: string|null, department_id: int|null, branch_id: int|null, is_active: bool, seats: int|null, sections: list<array{id: int, name: string, is_active: bool, seats: int|null}>}>
     */
    public function classes(User $user, bool $archived = false): array
    {
        $classes = $this->classes->query($user)->with('academicSessions:id')
            ->when(! $archived, fn ($query) => $query->whereNull('archived_at'))
            ->withCount(['students as taken' => fn ($query) => $query->where('status', 'active')])
            ->orderBy('sort_order')->orderBy('name')->get();
        $sections = StudentSection::query()->whereIn('class_id', $classes->modelKeys())
            ->when(! $archived, fn ($query) => $query->whereNull('archived_at'))
            ->withCount(['students as taken' => fn ($query) => $query->where('status', 'active')])
            ->orderBy('sort_order')->orderBy('name')->get()->groupBy('class_id');
        // A teacher of single sections chooses only between those.
        foreach ($this->classes->sectionLimits($user) as $classId => $own) {
            $sections->put($classId, $sections->get($classId, new Records)->whereIn('id', $own));
        }
        $seats = fn (MadrasaClass|StudentSection $place): ?int => $place->capacity === null ? null : max(0, $place->capacity - (int) $place->getAttribute('taken'));

        return array_values($classes->map(fn (MadrasaClass $class): array => [
            'id' => $class->id,
            'name' => $class->name,
            'session_ids' => $this->sessionIds($class),
            'other_session' => $this->otherSession($class),
            'department_id' => $class->department_id,
            'branch_id' => $class->branch_id,
            'is_active' => $class->is_active,
            'seats' => $seats($class),
            'sections' => array_values($sections->get($class->id, new Records)->map(fn (StudentSection $section): array => [
                'id' => $section->id, 'name' => $section->name, 'is_active' => $section->is_active, 'seats' => $seats($section),
            ])->all()),
        ])->all());
    }

    /** @return Records<int, AcademicSession> */
    private function records(): Records
    {
        return $this->sessions ??= AcademicSession::query()->orderByDesc('is_current')->orderByDesc('starts_at')->orderByDesc('id')->get();
    }
}

<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\StaffAttendance;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Who an operator may record at the scanner, and the recording itself.
 * Card scans and manual search share these rules.
 */
class QrCheckInService
{
    private const ATTENDED = ['present', 'late', 'half_day'];

    public function __construct(private readonly AttendanceService $attendance) {}

    /** @return array<string, mixed> */
    public function student(Tenant $tenant, User $actor, int $studentId, string $note): array
    {
        // Permission first, so a refusal says nothing about the person.
        $student = $this->studentsFor($tenant, $actor)->whereKey($studentId)
            ->with(['class:id,name', 'section:id,name'])->first();
        if ($student === null) {
            $this->refuse(__('You are not allowed to record attendance for this person.'));
        }
        if ($student->status !== 'active') {
            $this->refuse(__('This person is not active.'));
        }
        if ($student->class_id === null) {
            $this->refuse(__('This student needs a class before attendance can be recorded.'));
        }

        $now = $this->now($tenant);
        $session = $this->session($now);
        $existing = Attendance::query()->where('tenant_id', $tenant->id)->where('student_id', $student->id)
            ->where('class_id', $student->class_id)->whereDate('date', $now->toDateString())
            ->where('session', $session)->first();

        if ($existing === null) {
            $this->attendance->saveStudentAttendance($tenant, $now->toDateString(), $session, [[
                'student_id' => (int) $student->id, 'class_id' => (int) $student->class_id,
                'section_id' => $student->section_id, 'status' => 'present', 'note' => $note,
            ]], (int) $actor->id);
        }

        return $this->result($tenant, $actor, $now, $session, $existing, [
            'kind' => 'student',
            'name' => $student->name,
            'identifier' => $student->admission_number ?? $student->roll_number,
            'className' => $student->class?->name,
            'sectionName' => $student->section?->name,
            'photo' => $student->photo ? route('student-files.students.photo', $student) : null,
        ]);
    }

    /** @return array<string, mixed> */
    public function staff(Tenant $tenant, User $actor, int $userId, string $note): array
    {
        $role = $this->role($tenant, $actor);
        if ($userId === (int) $actor->id && ! $this->isAdmin($role)) {
            $this->refuse(__('You cannot check yourself in. Ask an administrator to scan your card.'));
        }

        $person = $this->staffFor($tenant, $actor)?->whereKey($userId)->first();
        if ($person === null) {
            $this->refuse(__('You are not allowed to record attendance for this person.'));
        }

        $now = $this->now($tenant);
        $session = $this->session($now);
        $existing = StaffAttendance::query()->where('tenant_id', $tenant->id)->where('user_id', $person->id)
            ->whereDate('date', $now->toDateString())->where('session', $session)->first();

        if ($existing === null) {
            $this->attendance->saveStaffAttendance($tenant, $now->toDateString(), $session, [[
                'user_id' => (int) $person->id, 'status' => 'present', 'note' => $note,
                'role_snapshot' => $this->role($tenant, $person),
            ]], (int) $actor->id);
        }

        return $this->result($tenant, $actor, $now, $session, $existing, [
            'kind' => 'staff',
            'name' => $person->name,
            'identifier' => null,
            'className' => null,
            'sectionName' => null,
            'photo' => $person->avatar,
        ]);
    }

    /**
     * Manual fallback for a missing or unreadable card.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function search(Tenant $tenant, User $actor, string $term): Collection
    {
        if (mb_strlen($term) < 2) {
            return collect();
        }

        $like = '%'.$term.'%';
        $students = $this->studentsFor($tenant, $actor)->where('status', 'active')
            ->where(fn (Builder $query) => $query->where('name', 'like', $like)
                ->orWhere('admission_number', 'like', $like)
                ->orWhere('roll_number', 'like', $like))
            ->with(['class:id,name', 'section:id,name'])
            ->orderBy('name')->limit(10)->get()
            ->map(fn (Student $student): array => [
                'type' => 'student',
                'id' => (int) $student->id,
                'name' => $student->name,
                'identifier' => $student->admission_number ?? $student->roll_number,
                'detail' => trim(($student->class?->name ?? '').' '.($student->section?->name ?? '')),
            ]);

        $staff = $this->staffFor($tenant, $actor)
            ?->where('users.name', 'like', $like)->orderBy('users.name')->limit(10)->get()
            ->map(fn (User $user): array => [
                'type' => 'staff', 'id' => (int) $user->id, 'name' => $user->name,
                'identifier' => null, 'detail' => '',
            ]);

        return collect($students->all())->concat($staff?->all() ?? [])->values();
    }

    /** @return Builder<Student> */
    private function studentsFor(Tenant $tenant, User $actor): Builder
    {
        $query = Student::query()->where('tenant_id', $tenant->id);
        $role = $this->role($tenant, $actor);

        if ($this->isAdmin($role)) {
            return $query;
        }
        if ($role === Tenant::ROLE_BRANCH_ADMIN) {
            return $actor->branch_id === null
                ? $query->whereRaw('1 = 0')
                : $query->where('branch_id', $actor->branch_id);
        }

        return $query->whereIn('class_id', $this->assignedClassIds($tenant, $actor));
    }

    /** Null when the operator may not record staff at all. */
    private function staffFor(Tenant $tenant, User $actor)
    {
        $role = $this->role($tenant, $actor);
        $isBranchAdmin = $role === Tenant::ROLE_BRANCH_ADMIN && $actor->branch_id !== null;
        if (! $this->isAdmin($role) && ! $isBranchAdmin) {
            return null;
        }

        return $tenant->users()
            ->wherePivotIn('role', [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER])
            ->when($isBranchAdmin, fn ($query) => $query->where('tenant_user.branch_id', $actor->branch_id));
    }

    /** @return list<int> */
    private function assignedClassIds(Tenant $tenant, User $teacher): array
    {
        $assigned = collect(['teacher_class' => 'user_id', 'timetable_slots' => 'teacher_id', 'courses' => 'teacher_id'])
            ->flatMap(fn (string $column, string $table) => DB::table($table)
                ->where('tenant_id', $tenant->id)->where($column, $teacher->id)->pluck('class_id'));

        return DB::table('classes')->where('tenant_id', $tenant->id)->whereIn('id', $assigned->filter()->unique())
            ->when($teacher->branch_id !== null, fn ($query) => $query->where('branch_id', $teacher->branch_id))
            ->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }

    private function role(Tenant $tenant, User $user): ?string
    {
        return DB::table('tenant_user')->where('tenant_id', $tenant->id)->where('user_id', $user->id)->value('role');
    }

    private function isAdmin(?string $role): bool
    {
        return in_array($role, [Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN], true);
    }

    private function now(Tenant $tenant): CarbonImmutable
    {
        return CarbonImmutable::now($tenant->timezone ?: 'Asia/Karachi');
    }

    private function session(CarbonImmutable $now): string
    {
        return $now->hour < 12 ? 'morning' : 'evening';
    }

    /**
     * @param  array<string, mixed>  $person
     * @return array<string, mixed>
     */
    private function result(Tenant $tenant, User $actor, CarbonImmutable $now, string $session, Attendance|StaffAttendance|null $existing, array $person): array
    {
        $markedAt = $existing?->marked_at;

        return [
            ...$person,
            'outcome' => match (true) {
                $existing === null => 'recorded',
                in_array($existing->status, self::ATTENDED, true) => 'duplicate',
                default => 'unchanged',
            },
            'status' => $existing?->status ?? 'present',
            'session' => $session,
            'date' => $now->toDateString(),
            'time' => $existing === null ? $now->format('H:i') : ($markedAt instanceof CarbonInterface
                ? $markedAt->setTimezone($tenant->timezone ?: 'Asia/Karachi')->format('H:i')
                : null),
            'recordedBy' => $existing === null ? $actor->name : User::query()->whereKey($existing->marked_by)->value('name'),
            'reference' => (string) str()->uuid(),
        ];
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['token' => $message]);
    }
}

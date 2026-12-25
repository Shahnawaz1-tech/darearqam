<?php

namespace App\Services\Attendance;

use App\Models\Attendance;
use App\Models\StaffAttendance;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Support\StudentAccess;
use App\Support\WhatsApp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;

/** The lists a register shows: who belongs in it and what is saved so far. */
class Register
{
    /** Without a class the list is only for finding somebody. */
    public const WITHOUT_CLASS = 100;

    public function __construct(private readonly StudentAccess $access, private readonly ApprovedLeave $leave) {}

    /**
     * @return Collection<int, array<string, mixed>> In the order of the roll numbers.
     */
    public function students(User $user, string $date, string $session, ?int $classId, ?int $sectionId, string $search = ''): Collection
    {
        $students = $this->access->scope(Student::active(), $user)->whereNotNull('class_id')
            ->with([
                'attendances' => fn ($query) => $query->whereDate('date', $date)->where('session', $session)->with('markedBy:id,name')->orderByDesc('id'),
                'class:id,name', 'section:id,name',
                'guardians' => fn ($query) => $query->orderByDesc('is_primary')->orderBy('id'),
            ])
            ->when($classId, fn (Builder $query) => $query->where('class_id', $classId))
            ->when($sectionId, fn (Builder $query) => $query->where('section_id', $sectionId))
            ->when($search !== '', fn (Builder $query) => self::matching($query, $search))
            // Of a whole madrasa only a part fits, so those whose parents should hear come first.
            ->when($classId === null, fn (Builder $query) => $query->orderByDesc(Attendance::query()->selectRaw('1')->whereColumn('attendances.student_id', 'students.id')
                ->whereDate('date', $date)->where('session', $session)->whereIn('status', ['absent', 'late', 'leave'])->limit(1)))
            ->orderBy('class_id')->orderBy('name')
            ->when($classId === null, fn (Builder $query) => $query->limit(self::WITHOUT_CLASS))
            ->get(['id', 'name', 'father_name', 'roll_number', 'admission_number', 'class_id', 'section_id', 'photo', 'guardian_phone']);
        $leave = $this->leave->ofStudents($students->modelKeys(), $date);

        return $students
            ->sort(fn (Student $one, Student $two): int => [$one->class_id, $one->roll_number === null] <=> [$two->class_id, $two->roll_number === null]
                ?: strnatcasecmp((string) $one->roll_number, (string) $two->roll_number) ?: strnatcasecmp($one->name, $two->name))
            ->values()->toBase()->map(function (Student $student) use ($leave, $session): array {
                /** @var Attendance|null $record */
                $record = $student->attendances->first();

                return [
                    'id' => $student->id,
                    'name' => $student->name,
                    'father_name' => $student->father_name,
                    'roll_number' => $student->roll_number,
                    'admission_number' => $student->admission_number,
                    'class_id' => $student->class_id,
                    'class_name' => $student->class?->name,
                    'section_id' => $student->section_id,
                    'section_name' => $student->section?->name,
                    'photo_url' => $student->photo ? route('student-files.students.photo', $student) : null,
                    'on_leave' => isset($leave[$student->id]),
                    'session' => $session,
                    ...self::record($record),
                    // Only for those the office may need to tell: other parents' numbers stay on the server.
                    'whatsapp' => in_array($record?->status, ['absent', 'late', 'leave'], true) ? WhatsApp::forParent($student) : null,
                ];
            });
    }

    /**
     * Teachers ("staff") and other staff ("member").
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function staff(Tenant $tenant, string $date, string $session, string $role = 'all', string $search = '', ?int $branchId = null): Collection
    {
        $people = self::people($tenant, $role, $search, $branchId)->get(['users.id', 'users.name', 'users.email', 'users.avatar_path']);
        $records = StaffAttendance::query()->whereDate('date', $date)->where('session', $session)
            ->whereIn('user_id', $people->modelKeys())->with('markedBy:id,name')->get()->keyBy('user_id');
        $leave = $this->leave->ofStaff($people->modelKeys(), $date);

        return $people->toBase()->map(fn (User $person): array => [
            'id' => $person->id,
            'name' => $person->name,
            'email' => $person->email,
            'role' => $person->pivot->role,
            'avatar_url' => $person->avatar,
            'on_leave' => isset($leave[$person->id]),
            ...self::record($records->get($person->id)),
        ])->values();
    }

    /** @return BelongsToMany<User, Tenant> Those whose attendance is taken as staff. */
    public static function people(Tenant $tenant, string $role = 'all', string $search = '', ?int $branchId = null): BelongsToMany
    {
        return $tenant->users()
            ->wherePivotIn('role', match ($role) {
                'staff' => [Tenant::ROLE_STAFF],
                'member' => [Tenant::ROLE_MEMBER],
                default => [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER],
            })
            ->wherePivotNull('suspended_at')
            ->when($branchId !== null, fn ($query) => $query->where('tenant_user.branch_id', $branchId))
            ->when($search !== '', fn ($query) => $query->where(fn ($match) => $match
                ->where('users.name', 'like', self::like($search))->orWhere('users.email', 'like', self::like($search))));
    }

    /**
     * @param  Builder<Student>  $query
     * @return Builder<Student>
     */
    public static function matching(Builder $query, string $search): Builder
    {
        return $query->where(fn (Builder $match) => $match->where('students.name', 'like', self::like($search))
            ->orWhere('students.roll_number', 'like', self::like($search))
            ->orWhere('students.admission_number', 'like', self::like($search)));
    }

    /** @return array<string, mixed> */
    private static function record(Attendance|StaffAttendance|null $record): array
    {
        return [
            'status' => $record?->status,
            'attendance_id' => $record?->id,
            'note' => $record?->note,
            'check_in' => $record?->check_in === null ? null : substr($record->check_in, 0, 5),
            'check_out' => $record?->check_out === null ? null : substr($record->check_out, 0, 5),
            'marked_at' => $record?->marked_at?->toIso8601String(),
            'marked_by' => $record?->markedBy?->name,
        ];
    }

    private static function like(string $search): string
    {
        return '%'.addcslashes($search, '%_\\').'%';
    }
}

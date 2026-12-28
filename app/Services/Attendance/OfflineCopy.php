<?php

namespace App\Services\Attendance;

use App\Models\LeaveRequest;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Support\StudentAccess;
use App\Support\TeacherScope;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What a device takes along to work without a connection: names, classes and
 * recent attendance, never more than the person may see here.
 */
class OfflineCopy
{
    /** They mark attendance on the device. Everybody else only reads. */
    public const RECORDERS = [Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN, Tenant::ROLE_BRANCH_ADMIN, Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER];

    public const MOST_CLASSES = 40;

    private const MOST_STUDENTS = 5000;

    /** So many days of attendance go along. */
    private const DAYS = 30;

    public function __construct(
        private readonly AttendanceSettings $settings,
        private readonly SessionClock $clock,
        private readonly MarkingRules $rules,
        private readonly StudentAccess $students,
        private readonly TeacherScope $teaching,
    ) {}

    /** @return Collection<int, \stdClass> The classes this person may take along, each with its number of students. */
    public function classes(User $user, Tenant $tenant, string $role): Collection
    {
        if (in_array($role, [Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT], true)) {
            return collect();
        }
        $query = DB::table('classes')->where('tenant_id', $tenant->id)->where('is_active', true);
        if (in_array($role, [Tenant::ROLE_BRANCH_ADMIN, Tenant::ROLE_ACCOUNTANT], true)) {
            $query->where('branch_id', $user->branch_id ?? -1);
        } elseif (in_array($role, [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER], true)) {
            $query->whereIn('id', $this->teaching->lessons($user)->pluck('class')->unique()->all())
                ->when($user->branch_id !== null, fn ($classes) => $classes->where('branch_id', $user->branch_id));
        }
        $classes = $query->orderBy('name')->limit(200)->get(['id', 'name']);
        $counts = $this->students->scopeStudents($user)->where('status', 'active')->whereIn('class_id', $classes->pluck('id'))
            ->toBase()->groupBy('class_id')->selectRaw('class_id, COUNT(*) as total')->pluck('total', 'class_id');

        return $classes->each(fn (\stdClass $class) => $class->students = (int) ($counts[$class->id] ?? 0));
    }

    public function ownStudent(User $user, Tenant $tenant): ?Student
    {
        return Student::query()->where('tenant_id', $tenant->id)->where('user_id', $user->id)->where('status', 'active')->first();
    }

    /**
     * @param  list<int>  $classIds  Checked before: only classes this person may take along.
     * @return array<string, mixed>
     */
    public function make(User $user, Tenant $tenant, string $role, array $classIds): array
    {
        $copy = [
            'tenantId' => (int) $tenant->id,
            'tenantName' => $tenant->name,
            'userId' => (int) $user->id,
            'userName' => $user->name,
            // The offline register has no server to ask, so it speaks the language of its copy.
            'locale' => app()->getLocale(),
            'role' => $role,
            'timezone' => $tenant->timezone ?: 'Asia/Karachi',
            'syncedAt' => now()->toIso8601String(),
            'sessions' => $this->settings->options(),
            'sessionNames' => $this->settings->names(),
            'daysBack' => $this->daysBack($user),
            'closesDaysOff' => $this->settings->all()['block_off_days'],
            'leave' => [], 'classes' => [], 'students' => [], 'attendance' => [], 'children' => [],
        ];

        return match ($role) {
            Tenant::ROLE_STUDENT => [...$copy, ...$this->ofStudent($user, $tenant)],
            Tenant::ROLE_PARENT => [...$copy, 'children' => $this->children($user, $tenant)],
            default => $classIds === [] ? $copy : [...$copy, ...$this->ofClasses($user, $tenant, $classIds)],
        };
    }

    /** How many days before today can still be marked: the madrasa sets a limit for devices and one for people. */
    private function daysBack(User $user): int
    {
        $rules = $this->settings->all();

        return min($rules['offline_days'], ($this->rules->isOffice($user) ? $rules['office_edit_days'] : $rules['teacher_edit_days']) ?? $rules['offline_days']);
    }

    /** @return array<string, mixed> */
    private function ofStudent(User $user, Tenant $tenant): array
    {
        $student = $this->ownStudent($user, $tenant);
        if ($student === null) {
            return [];
        }

        return [
            'students' => [[...$this->person($student), 'className' => $student->class?->name]],
            'classes' => $student->class === null ? [] : [['id' => $student->class->id, 'name' => $student->class->name]],
            'attendance' => $this->attendance($tenant, [$student->id], 60),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function children(User $user, Tenant $tenant): array
    {
        return array_values(Student::query()->where('tenant_id', $tenant->id)
            ->whereHas('guardians', fn ($query) => $query->where('user_id', $user->id)->where('tenant_id', $tenant->id))
            ->with(['class:id,name', 'section:id,name'])->limit(30)->get()
            ->map(fn (Student $child): array => [
                ...$this->person($child), 'className' => $child->class?->name,
                // The last ones, however long ago: a family also looks after the holidays.
                'attendance' => $this->attendance($tenant, [$child->id], 30, recent: false),
            ])->all());
    }

    /**
     * @param  list<int>  $classIds
     * @return array<string, mixed>
     */
    private function ofClasses(User $user, Tenant $tenant, array $classIds): array
    {
        // Only those this person sees here too: the own sections of a teacher, the own branch of a branch admin.
        $students = $this->students->scopeStudents($user)->where('status', 'active')->whereIn('class_id', $classIds)
            ->with('section:id,name')->orderBy('name')->limit(self::MOST_STUDENTS)
            ->get(['id', 'name', 'roll_number', 'admission_number', 'class_id', 'section_id']);
        abort_if($students->count() >= self::MOST_STUDENTS, 422, __('Choose fewer classes so the offline roster stays manageable.'));
        $ids = array_values($students->modelKeys());
        $daysOff = [];

        return [
            'classes' => DB::table('classes')->where('tenant_id', $tenant->id)->whereIn('id', $classIds)->orderBy('name')->get(['id', 'name', 'branch_id'])
                ->map(function (\stdClass $class) use (&$daysOff): array {
                    $branchId = $class->branch_id === null ? null : (int) $class->branch_id;

                    return ['id' => (int) $class->id, 'name' => $class->name, 'daysOff' => $daysOff[(string) $branchId] ??= $this->daysOff($branchId)];
                })->all(),
            'students' => array_values($students->map($this->person(...))->all()),
            'attendance' => $ids === [] ? [] : $this->attendance($tenant, $ids, 12000),
            // Approved leave, so an absence is not marked by mistake.
            'leave' => LeaveRequest::query()->where('status', 'approved')->whereIn('student_id', $ids)
                ->whereDate('to_date', '>=', CarbonImmutable::parse($this->clock->today())->subDays($this->daysBack($user))->toDateString())
                ->get(['student_id', 'from_date', 'to_date'])
                ->map(fn (LeaveRequest $leave): array => [
                    'studentId' => $leave->student_id, 'from' => $leave->from_date->toDateString(), 'to' => $leave->to_date->toDateString(),
                ])->all(),
        ];
    }

    /** @return array<string, string> The days off while the copy is in use, each with the name of the holiday or "" for the weekly one. */
    private function daysOff(?int $branchId): array
    {
        $rules = $this->settings->all();
        $today = CarbonImmutable::parse($this->clock->today());
        $days = [];
        for ($number = -$rules['offline_days']; $number <= $rules['offline_device_days']; $number++) {
            $day = $today->addDays($number)->toDateString();
            $name = $this->clock->dayOff($day, $branchId);
            if ($name !== null) {
                $days[$day] = $name;
            }
        }

        return $days;
    }

    /**
     * @param  list<int>  $studentIds
     * @return list<array<string, mixed>>
     */
    private function attendance(Tenant $tenant, array $studentIds, int $most, bool $recent = true): array
    {
        return array_values(DB::table('attendances')->where('tenant_id', $tenant->id)->whereIn('student_id', $studentIds)
            ->when($recent, fn ($query) => $query->whereDate('date', '>=', CarbonImmutable::parse($this->clock->today())->subDays(self::DAYS)->toDateString()))
            ->orderByDesc('date')->limit($most)->get(['student_id', 'class_id', 'date', 'session', 'status'])
            ->map(fn (\stdClass $row): array => [
                'studentId' => (int) $row->student_id, 'classId' => (int) $row->class_id,
                'date' => substr((string) $row->date, 0, 10), 'session' => $row->session, 'status' => $row->status,
            ])->all());
    }

    /** @return array<string, mixed> */
    private function person(Student $student): array
    {
        return [
            'id' => (int) $student->id,
            'name' => $student->name,
            'rollNumber' => $student->roll_number,
            'admissionNumber' => $student->admission_number,
            'classId' => $student->class_id === null ? null : (int) $student->class_id,
            'sectionId' => $student->section_id === null ? null : (int) $student->section_id,
            'sectionName' => $student->section?->name,
        ];
    }
}

<?php

namespace App\Services\Attendance;

use App\Models\Attendance;
use App\Models\MadrasaClass;
use App\Models\StaffAttendance;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Academics\AcademicOptions;
use App\Support\ClassAccess;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Whose attendance a list is about. The dashboard and the reports ask here, so
 * a filter means the same everywhere and nobody sees more than they may.
 *
 * @phpstan-type Filters array{year: string, department: string, branch: string, class: string, section: string, session: string, status: string, teacher: string, staff: string, student: string, search: string, from: string, to: string}
 */
class AttendanceQuery
{
    public const NO_FILTERS = [
        'year' => '', 'department' => '', 'branch' => '', 'class' => '', 'section' => '', 'session' => 'all', 'status' => '',
        'teacher' => '', 'staff' => '', 'student' => '', 'search' => '', 'from' => '', 'to' => '',
    ];

    /** @var array<string, list<int>|null> */
    private array $classIds = [];

    public function __construct(
        private readonly StudentAccess $access,
        private readonly ClassAccess $classes,
        private readonly AcademicOptions $options,
        private readonly TenantContext $context,
    ) {}

    /**
     * The active students of today's classes.
     *
     * @param  Filters  $filters
     * @return Builder<Student>
     */
    public function students(User $user, array $filters): Builder
    {
        $classIds = $this->classIds($user, $filters);

        return $this->people($this->access->scopeStudents($user), $filters)
            ->where('students.status', 'active')->whereNotNull('students.class_id')
            ->when($classIds !== null, fn (Builder $query) => $query->whereIn('students.class_id', $classIds))
            ->when($filters['section'] !== '', fn (Builder $query) => $query->where('students.section_id', (int) $filters['section']));
    }

    /**
     * Saved records of the period, joined with their students. The class is the
     * one the student was in on that day.
     *
     * @param  Filters  $filters
     * @return Builder<Attendance>
     */
    public function records(User $user, array $filters): Builder
    {
        $classIds = $this->classIds($user, $filters);
        $students = $this->people($this->access->scopeStudents($user), $filters)->select('students.id');

        return Days::between(Attendance::query(), 'attendances.date', $filters['from'], $filters['to'])
            ->join('students', 'students.id', '=', 'attendances.student_id')
            ->whereIn('attendances.student_id', $students)
            ->when($classIds !== null, fn (Builder $query) => $query->whereIn('attendances.class_id', $classIds))
            ->when($filters['section'] !== '', fn (Builder $query) => $query->where('attendances.section_id', (int) $filters['section']))
            ->when($filters['session'] !== 'all', fn (Builder $query) => $query->where('attendances.session', $filters['session']));
    }

    /** Whether the person may see the attendance of teachers and staff at all. */
    public function seesStaff(User $user): bool
    {
        return $user->can('viewAny', StaffAttendance::class);
    }

    /**
     * Teachers ("staff") and other staff ("member").
     *
     * @param  Filters  $filters
     * @return BelongsToMany<User, Tenant>
     */
    public function staff(User $user, array $filters, string $role = 'all'): BelongsToMany
    {
        $tenant = $this->context->current();
        abort_unless($tenant instanceof Tenant && $this->seesStaff($user), 403);
        $branchId = $this->access->branchLimit($user) ?? ($filters['branch'] === '' ? null : (int) $filters['branch']);

        return Register::people($tenant, $role, $filters['search'], $branchId)
            ->when($filters['staff'] !== '', fn ($query) => $query->where('users.id', (int) $filters['staff']));
    }

    /**
     * @param  Filters  $filters
     * @return Builder<StaffAttendance>
     */
    public function staffRecords(User $user, array $filters, string $role = 'all'): Builder
    {
        return Days::between(StaffAttendance::query(), 'staff_attendances.date', $filters['from'], $filters['to'])
            ->join('users', 'users.id', '=', 'staff_attendances.user_id')
            ->whereIn('staff_attendances.user_id', $this->staff($user, $filters, $role)->pluck('users.id'))
            ->when($filters['session'] !== 'all', fn (Builder $query) => $query->where('staff_attendances.session', $filters['session']));
    }

    /**
     * The classes the filters leave over. Null: no filter speaks about classes.
     *
     * @param  Filters  $filters
     * @return list<int>|null
     */
    public function classIds(User $user, array $filters): ?array
    {
        if ($filters['class'].$filters['department'].$filters['year'].$filters['teacher'] === '') {
            return null;
        }
        $key = implode('|', [$user->id, $filters['class'], $filters['department'], $filters['year'], $filters['teacher']]);

        return $this->classIds[$key] ??= array_values($this->classes($user, $filters)->map(fn (MadrasaClass $class): int => $class->id)->all());
    }

    /**
     * @param  Filters  $filters
     * @return Collection<int, MadrasaClass> In the order of the class list.
     */
    public function classes(User $user, array $filters): Collection
    {
        $classes = $this->classes->query($user)
            ->when($filters['class'] !== '', fn (Builder $query) => $query->whereKey((int) $filters['class']))
            ->when($filters['department'] !== '', fn (Builder $query) => $query->where('classes.department_id', (int) $filters['department']))
            ->when($filters['teacher'] !== '', fn (Builder $query) => $query->whereIn('classes.id', self::assignments()->where('teacher_id', (int) $filters['teacher'])->pluck('class_id')))
            ->with('academicSessions:id')->orderBy('sort_order')->orderBy('name')->get()->toBase();

        return $filters['year'] === '' ? $classes : $classes->filter(function (MadrasaClass $class) use ($filters): bool {
            $years = $this->options->sessionIds($class);

            // A class without a session belongs to every one of them.
            return $years === [] || in_array((int) $filters['year'], $years, true);
        })->values();
    }

    /** @return Collection<int, \stdClass> Which teacher works in which class, from all three places that say so. */
    public static function assignments(): Collection
    {
        $tenantId = app(TenantContext::class)->current()?->getKey();

        return DB::table('teacher_class')->where('tenant_id', $tenantId)->whereNotNull('user_id')->select(['class_id', 'user_id as teacher_id'])
            ->union(DB::table('timetable_slots')->where('tenant_id', $tenantId)->whereNotNull('teacher_id')->select(['class_id', 'teacher_id']))
            ->union(DB::table('courses')->where('tenant_id', $tenantId)->whereNotNull('teacher_id')->whereNotNull('class_id')->select(['class_id', 'teacher_id']))
            ->get()->map(fn (object $row): array => ['class_id' => (int) $row->class_id, 'teacher_id' => (int) $row->teacher_id]);
    }

    /**
     * @param  Builder<Student>  $query
     * @param  Filters  $filters
     * @return Builder<Student>
     */
    private function people(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['student'] !== '', fn (Builder $one) => $one->where('students.id', (int) $filters['student']))
            ->when($filters['branch'] !== '', fn (Builder $one) => $one->where('students.branch_id', (int) $filters['branch']))
            ->when($filters['search'] !== '', fn (Builder $one) => Register::matching($one, $filters['search']));
    }
}

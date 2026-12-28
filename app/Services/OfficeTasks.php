<?php

namespace App\Services;

use App\Models\AdmissionApplication;
use App\Models\ContactInquiry;
use App\Models\Exam;
use App\Models\ExamRecheck;
use App\Models\Student;
use App\Models\User;
use App\Services\Attendance\AttendanceFigures;
use App\Services\Attendance\AttendanceQuery;
use App\Services\Attendance\SessionClock;
use App\Support\ClassAccess;
use App\Support\NavigationPermissions;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;

/** What waits for the office right now. Each line leads to the page where it is done. */
class OfficeTasks
{
    public function __construct(
        private readonly AttendanceFigures $attendance,
        private readonly SessionClock $clock,
        private readonly StudentAccess $students,
        private readonly ClassAccess $classes,
        private readonly NavigationPermissions $permissions,
        private readonly TenantContext $context,
    ) {}

    /**
     * @param  int|null  $branchId  The branch an owner looks at. Everybody else stays in the own one.
     * @return list<array{key: string, count: int, href: string}> Only what there is something of.
     */
    public function for(User $user, ?int $branchId = null): array
    {
        $can = $this->permissions->for($user);
        $branchId = $this->students->branchLimit($user) ?? $branchId;
        $waiting = $this->attendance->waiting($user, true, $branchId);
        $today = $this->clock->today();
        $session = $this->clock->current();
        $lines = [
            ['registers', $this->missingRegisters($user, $branchId), route('admin.attendance.index', ['date' => $today, 'session' => $session['key'] ?? null], false)],
            ['applications', ! Gate::forUser($user)->allows('viewAny', AdmissionApplication::class) ? 0 : AdmissionApplication::query()->where('status', 'pending')
                ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))->count(), route('admin.admission-applications.index', ['status' => 'pending'], false)],
            ['admissions', $this->students->scope(Student::query(), $user)->where('status', 'pending_admission')
                ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))->count(), route('admin.students.index', ['status' => 'pending_admission'], false)],
            ['leave', $waiting['leave'], route('admin.leave.index', ['status' => 'pending'], false)],
            ['staffLeave', $waiting['staff_leave'] ?? 0, route('admin.leave.index', ['status' => 'pending', 'people' => 'staff'], false)],
            ['corrections', $waiting['corrections'], route('admin.attendance.corrections', absolute: false)],
            ['results', Exam::query()->notCancelled()->where('is_published', false)->whereDate('exam_date', '<', $today)
                ->whereIn('class_id', $this->classes->query($user)->when($branchId !== null, fn ($query) => $query->where('classes.branch_id', $branchId))->select('classes.id'))
                ->count(), route('admin.exams.index', ['status' => 'draft'], false)],
            ['rechecks', ExamRecheck::query()->where('status', 'pending')
                ->whereHas('exam', fn ($exam) => $exam->whereIn('class_id', $this->classes->query($user)->when($branchId !== null, fn ($query) => $query->where('classes.branch_id', $branchId))->select('classes.id')))
                ->count(), route('admin.rechecks.index', absolute: false)],
            // These two reach the madrasa before they belong to a branch.
            ['registrations', ! ($can['registrations.review'] ?? false) ? 0 : User::query()->where('registration_tenant_id', $this->context->current()?->getKey())
                ->where('registration_status', 'pending')->count(), route('admin.user-approvals.index', absolute: false)],
            ['inquiries', ! ($can['notices.manage'] ?? false) ? 0 : ContactInquiry::query()->where('status', 'new')->count(), route('admin.contact-inquiries.index', absolute: false)],
        ];

        return array_values(array_map(
            fn (array $line): array => ['key' => $line[0], 'count' => $line[1], 'href' => $line[2]],
            array_filter($lines, fn (array $line): bool => $line[1] > 0),
        ));
    }

    /** Registers of the running session that are not complete. None before it opens or on a day off. */
    private function missingRegisters(User $user, ?int $branchId): int
    {
        $session = $this->clock->current();
        $today = $this->clock->today();
        if ($session === null || $this->clock->state($session) === 'early' || $this->clock->dayOff($today, $branchId) !== null) {
            return 0;
        }

        return $this->attendance->registers($user, [...AttendanceQuery::NO_FILTERS, 'branch' => (string) $branchId, 'session' => $session['key'], 'from' => $today, 'to' => $today])['missing'];
    }
}

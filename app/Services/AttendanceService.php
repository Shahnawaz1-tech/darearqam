<?php

namespace App\Services;

use App\Jobs\EvaluateAttendanceAlerts;
use App\Models\Attendance;
use App\Models\MadrasaClass;
use App\Models\StaffAttendance;
use App\Models\Student;
use App\Models\StudentAttendanceHistory;
use App\Models\StudentSection;
use App\Models\Tenant;
use App\Models\User;
use App\Support\StudentAccess;
use App\Support\WhatsApp;
use App\Tenancy\TenantContext;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AttendanceService
{
    public function __construct(
        private readonly StudentAccess $studentAccess,
        private readonly TenantContext $tenantContext,
    ) {}

    // ── Students ────────────────────────────────────────────────────────────

    /**
     * Save bulk student attendance using upsert. Returns number of rows written.
     *
     * @param  array<int, array{student_id:int, class_id:int, status:string|null, note?:string|null}>  $entries
     */
    public function saveStudentAttendance(
        Tenant $tenant,
        string $date,
        string $session,
        array  $entries,
        int    $markedBy,
    ): int {
        $now  = now();
        $rows = [];

        // Build a map of previous statuses for history
        $studentIds = array_column($entries, 'student_id');
        $previous   = Attendance::where('tenant_id', $tenant->id)
            ->whereIn('student_id', $studentIds)
            ->whereDate('date', $date)
            ->where('session', $session)
            ->get(['student_id', 'class_id', 'status'])
            ->mapWithKeys(fn (Attendance $a) => [
                $a->student_id.'-'.$a->class_id => $a->status,
            ]);

        foreach ($entries as $entry) {
            if ($entry['status'] === null) {
                continue;
            }
            $rows[] = [
                'tenant_id'  => $tenant->id,
                'student_id' => $entry['student_id'],
                'class_id'   => $entry['class_id'],
                'section_id' => $entry['section_id'] ?? null,
                'date'       => $date,
                'session'    => $session,
                'status'     => $entry['status'],
                'note'       => $entry['note'] ?? null,
                'marked_by'  => $markedBy,
                'marked_at'  => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($rows === []) {
            return 0;
        }

        DB::table('attendances')->upsert(
            $rows,
            ['student_id', 'date', 'class_id', 'session'],
            ['status', 'note', 'section_id', 'marked_by', 'marked_at', 'updated_at'],
        );

        EvaluateAttendanceAlerts::dispatch(
            (int) $tenant->id,
            array_values(array_unique(array_column($rows, 'student_id'))),
            $date,
            $session,
        )->afterCommit();

        // History audit
        foreach ($rows as $row) {
            $key  = $row['student_id'].'-'.$row['class_id'];
            $prev = $previous->get($key);
            if ($prev !== $row['status']) {
                StudentAttendanceHistory::create([
                    'tenant_id'       => $tenant->id,
                    'student_id'      => $row['student_id'],
                    'class_id'        => $row['class_id'],
                    'date'            => $row['date'],
                    'session'         => $row['session'],
                    'previous_status' => $prev,
                    'new_status'      => $row['status'],
                    'changed_by'      => $markedBy,
                ]);
            }
        }

        return count($rows);
    }

    /** Insert an offline event without replacing a newer attendance record. */
    public function saveOfflineStudentAttendance(
        Tenant $tenant,
        string $date,
        string $session,
        int $studentId,
        int $classId,
        ?int $sectionId,
        string $status,
        int $markedBy,
    ): bool {
        $now = now();
        $inserted = DB::table('attendances')->insertOrIgnore([
            'tenant_id' => $tenant->id,
            'student_id' => $studentId,
            'class_id' => $classId,
            'section_id' => $sectionId,
            'date' => $date,
            'session' => $session,
            'status' => $status,
            'note' => 'Recorded offline and synchronized.',
            'marked_by' => $markedBy,
            'marked_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        if ($inserted !== 1) {
            return false;
        }

        StudentAttendanceHistory::create([
            'tenant_id' => $tenant->id,
            'student_id' => $studentId,
            'class_id' => $classId,
            'date' => $date,
            'session' => $session,
            'previous_status' => null,
            'new_status' => $status,
            'changed_by' => $markedBy,
        ]);

        EvaluateAttendanceAlerts::dispatch((int) $tenant->id, [$studentId], $date, $session)->afterCommit();

        return true;
    }

    // ── Staff ───────────────────────────────────────────────────────────────

    /**
     * Save bulk staff/teacher attendance using upsert.
     *
     * @param  array<int, array{user_id:int, status:string|null, note?:string|null, check_in?:string|null, check_out?:string|null, role_snapshot?:string|null}>  $entries
     */
    public function saveStaffAttendance(
        Tenant $tenant,
        string $date,
        string $session,
        array  $entries,
        int    $markedBy,
    ): int {
        $now  = now();
        $rows = [];

        foreach ($entries as $entry) {
            if ($entry['status'] === null) {
                continue;
            }
            $rows[] = [
                'tenant_id'     => $tenant->id,
                'user_id'       => $entry['user_id'],
                'date'          => $date,
                'session'       => $session,
                'status'        => $entry['status'],
                'note'          => $entry['note'] ?? null,
                'check_in'      => $entry['check_in'] ?? null,
                'check_out'     => $entry['check_out'] ?? null,
                'role_snapshot' => $entry['role_snapshot'] ?? null,
                'marked_by'     => $markedBy,
                'marked_at'     => $now,
                'created_at'    => $now,
                'updated_at'    => $now,
            ];
        }

        if ($rows === []) {
            return 0;
        }

        DB::table('staff_attendances')->upsert(
            $rows,
            ['tenant_id', 'user_id', 'date', 'session'],
            ['status', 'note', 'check_in', 'check_out', 'role_snapshot', 'marked_by', 'marked_at', 'updated_at'],
        );

        return count($rows);
    }

    // ── Summaries ────────────────────────────────────────────────────────────

    /**
     * @param  Collection<int, string|null>  $statuses
     * @return array{total:int, marked:int, unmarked:int, present:int, absent:int, late:int, half_day:int, leave:int, excused:int, percentage:float}
     */
    public function summarize(Collection $statuses): array
    {
        $counts = $statuses->countBy();
        $total  = $statuses->count();
        $marked = $statuses->filter()->count();
        return [
            'total'      => $total,
            'marked'     => $marked,
            'unmarked'   => $total - $marked,
            'present'    => $counts->get('present', 0),
            'absent'     => $counts->get('absent', 0),
            'late'       => $counts->get('late', 0),
            'half_day'   => $counts->get('half_day', 0),
            'leave'      => $counts->get('leave', 0),
            'excused'    => $counts->get('excused', 0),
            'percentage' => $total > 0
                ? round(
                    ($counts->get('present', 0) + $counts->get('late', 0) + $counts->get('half_day', 0) * 0.5)
                    / $total * 100,
                    1
                )
                : 0.0,
        ];
    }

    // ── Dashboard quick stats ─────────────────────────────────────────────

    /**
     * Returns attendance totals for the dashboard KPI cards.
     * Uses aggregate GROUP BY queries to avoid N+1.
     *
     * @return array{
     *   studentsPresent:int, studentsAbsent:int, studentsLate:int,
     *   staffPresent:int, staffAbsent:int,
     *   overallPct:float,
     *   activeTeachers:int, activeStaff:int,
     * }
     */
    public function dashboardStats(Tenant $tenant, User $user, Carbon $date): array
    {
        // ── Student attendance today ──────────────────────────────────
        $studentAtt = Attendance::whereDate('date', $date)
            ->whereHas('student', fn ($q) => $this->studentAccess->scope($q, $user))
            ->selectRaw('status, count(*) as cnt')
            ->groupBy('status')
            ->pluck('cnt', 'status');

        $studentsPresent = (int) ($studentAtt['present'] ?? 0);
        $studentsAbsent  = (int) ($studentAtt['absent'] ?? 0);
        $studentsLate    = (int) ($studentAtt['late'] ?? 0);
        $studentsHalf    = (int) ($studentAtt['half_day'] ?? 0);
        $studentsTotal   = $studentAtt->sum();
        $studentsGood    = $studentsPresent + $studentsLate + (int) round($studentsHalf * 0.5);

        // ── Staff attendance today ────────────────────────────────────
        $staffAtt = StaffAttendance::whereDate('date', $date)
            ->selectRaw('status, count(*) as cnt')
            ->groupBy('status')
            ->pluck('cnt', 'status');

        $staffPresent = (int) ($staffAtt['present'] ?? 0);
        $staffAbsent  = (int) ($staffAtt['absent'] ?? 0);

        // ── Active teachers vs admin staff (by pivot role) ────────────
        $activeTeachers = $tenant->users()
            ->wherePivot('role', Tenant::ROLE_STAFF)
            ->count();

        $activeStaff = $tenant->users()
            ->wherePivot('role', Tenant::ROLE_MEMBER)
            ->count();

        $overallPct = $studentsTotal > 0
            ? round($studentsGood / $studentsTotal * 100, 1)
            : 0.0;

        return compact(
            'studentsPresent', 'studentsAbsent', 'studentsLate',
            'staffPresent', 'staffAbsent',
            'overallPct', 'activeTeachers', 'activeStaff',
        );
    }

    // ── Class roster for attendance entry ────────────────────────────────

    /**
     * Returns students prepared for the attendance entry table.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function studentsForAttendance(
        User   $user,
        Carbon $date,
        string $session,
        ?int   $classId,
        ?int   $sectionId,
        string $search = '',
    ): Collection {
        return $this->studentAccess->scope(Student::active(), $user)
            ->whereNotNull('class_id')
            ->with(['attendances' => fn ($q) => $q
                ->whereDate('date', $date)
                ->where('session', $session)])
            ->with(['class:id,name', 'section:id,name', 'guardians' => fn ($q) => $q->orderByDesc('is_primary')->orderBy('id')])
            ->when($classId, fn ($q) => $q->where('class_id', $classId))
            ->when($sectionId, fn ($q) => $q->where('section_id', $sectionId))
            ->when($search !== '', fn ($q) => $q->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('roll_number', 'like', "%{$search}%")
                  ->orWhere('admission_number', 'like', "%{$search}%");
            }))
            ->orderBy('class_id')
            ->orderBy('roll_number')
            ->orderBy('name')
            ->get(['id', 'name', 'father_name', 'roll_number', 'admission_number', 'class_id', 'section_id', 'photo', 'guardian_phone'])
            ->map(fn ($s) => [
                'id'            => $s->id,
                'name'          => $s->name,
                'father_name'   => $s->father_name,
                'roll_number'   => $s->roll_number,
                'admission_number' => $s->admission_number,
                'class_id'      => $s->class_id,
                'class_name'    => $s->class?->name,
                'section_id'    => $s->section_id,
                'section_name'  => $s->section?->name,
                'photo_url'     => $s->photo ? route('student-files.students.photo', $s) : null,
                'status'        => $s->attendances->first()?->status,
                'attendance_id' => $s->attendances->first()?->id,
                'note'          => $s->attendances->first()?->note,
                'session'       => $session,
                // Only for those the office may need to tell: other parents' numbers stay on the server.
                'whatsapp'      => in_array($s->attendances->first()?->status, ['absent', 'late'], true) ? WhatsApp::forParent($s) : null,
            ]);
    }

    /**
     * Returns staff/teacher members prepared for the attendance entry table.
     *
     * @param  'all'|'staff'|'member'  $roleFilter  'staff'=teachers, 'member'=admin-staff
     * @return Collection<int, array<string, mixed>>
     */
    public function staffForAttendance(
        Tenant $tenant,
        Carbon $date,
        string $session = 'daily',
        string $roleFilter = 'all',
        string $search = '',
        ?int $branchId = null,
    ): Collection {
        $roles = match ($roleFilter) {
            'staff'  => [Tenant::ROLE_STAFF],
            'member' => [Tenant::ROLE_MEMBER],
            default  => [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER],
        };

        $members = $tenant->users()
            ->wherePivotIn('role', $roles)
            ->when($branchId !== null, fn ($query) => $query->where('tenant_user.branch_id', $branchId))
            ->when($search !== '', fn ($q) => $q->where(function ($q) use ($search) {
                $q->where('users.name', 'like', "%{$search}%")
                  ->orWhere('users.email', 'like', "%{$search}%");
            }))
            ->get(['users.id', 'users.name', 'users.email', 'users.avatar_path']);

        $existingAttendance = StaffAttendance::whereDate('date', $date)
            ->where('tenant_id', $tenant->id)
            ->where('session', $session)
            ->whereIn('user_id', $members->pluck('id'))
            ->get(['id', 'user_id', 'status', 'note', 'check_in', 'check_out', 'marked_at'])
            ->keyBy('user_id');

        return $members->map(function (User $user) use ($existingAttendance): array {
            $record = $existingAttendance->get($user->id);
            return [
                'id'            => $user->id,
                'name'          => $user->name,
                'email'         => $user->email,
                'role'          => $user->pivot->role,
                'avatar_url'    => $user->avatar,
                'status'        => $record?->status,
                'attendance_id' => $record?->id,
                'note'          => $record?->note,
                'check_in'      => $record?->check_in,
                'check_out'     => $record?->check_out,
                'marked_at'     => $record?->marked_at?->toIso8601String(),
            ];
        });
    }

    // ── Sections helper ───────────────────────────────────────────────────

    /**
     * @return Collection<int, array{id:int, name:string, class_id:int}>
     */
    public function sectionsForClass(?int $classId): Collection
    {
        if ($classId === null) {
            return collect();
        }

        return StudentSection::where('class_id', $classId)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'class_id'])
            ->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'class_id' => $s->class_id]);
    }

    // ── Monthly summary for calendar heatmap ─────────────────────────────

    /**
     * @return array<string, array{working:int, present:int, percentage:float}>
     */
    public function monthlySummary(
        User   $user,
        Carbon $date,
        string $session,
        ?int   $classId,
    ): array {
        return Attendance::query()
            ->whereHas('student', fn ($q) => $this->studentAccess->scope($q, $user))
            ->whereBetween('date', [
                $date->copy()->startOfMonth()->toDateString(),
                $date->copy()->endOfMonth()->toDateString(),
            ])
            ->where('session', $session)
            ->when($classId, fn ($q) => $q->where('class_id', $classId))
            ->selectRaw('DATE(date) as day, status, count(*) as total')
            ->groupBy('day', 'status')
            ->get()
            ->groupBy('day')
            ->map(function ($rows): array {
                $count   = $rows->sum('total');
                $present = (int) $rows->whereIn('status', ['present', 'late'])->sum('total');
                $half    = (int) $rows->where('status', 'half_day')->sum('total');
                $good    = $present + (int) round($half * 0.5);
                return [
                    'working'    => (int) $count,
                    'present'    => $present,
                    'percentage' => $count > 0 ? round($good / $count * 100, 1) : 0.0,
                ];
            })
            ->toArray();
    }

    // ── Individual student history ────────────────────────────────────────

    /**
     * @return array<int, array{date:string, session:string, status:string, note:string|null}>
     */
    public function studentMonthlyHistory(Student $student, string $yearMonth): array
    {
        [$year, $month] = explode('-', $yearMonth);
        return Attendance::where('student_id', $student->id)
            ->whereYear('date', $year)
            ->whereMonth('date', $month)
            ->orderBy('date')
            ->get(['date', 'session', 'status', 'note'])
            ->map(fn ($a) => [
                'date'    => $a->date->toDateString(),
                'session' => $a->session,
                'status'  => $a->status,
                'note'    => $a->note,
            ])
            ->toArray();
    }
}

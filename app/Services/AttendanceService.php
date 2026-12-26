<?php

namespace App\Services;

use App\Jobs\EvaluateAttendanceAlerts;
use App\Models\Attendance;
use App\Models\StaffAttendance;
use App\Models\StaffAttendanceHistory;
use App\Models\Student;
use App\Models\StudentAttendanceHistory;
use App\Models\Tenant;
use App\Services\Attendance\ApprovedLeave;
use App\Services\Attendance\Rate;
use App\Tenancy\PlatformDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The only place that writes attendance. It changes just what is different,
 * keeps what it was not given, and writes the history in the same transaction.
 *
 * @phpstan-type Origin array{reason?: string|null, source?: string, correction_id?: int|null, leave_request_id?: int|null, marked_at?: \DateTimeInterface|null, keep_existing?: bool, allow_absent?: bool}
 */
class AttendanceService
{
    /** Kept as they were when an entry does not name them. */
    private const OPTIONAL = ['note', 'check_in', 'check_out'];

    public function __construct(private readonly ApprovedLeave $leave) {}

    // ── Students ────────────────────────────────────────────────────────────

    /**
     * Saves one session of one day. An entry without a status is left alone.
     * "Absent" becomes "leave" for a student whose leave is approved.
     *
     * @param  array<int, array{student_id: int, class_id: int, section_id?: int|null, status: string|null, note?: string|null, check_in?: string|null, check_out?: string|null}>  $entries
     * @param  Origin  $origin
     * @return int How many records are new or changed.
     */
    public function saveStudentAttendance(Tenant $tenant, string $date, string $session, array $entries, int $markedBy, array $origin = []): int
    {
        $entries = collect($entries)->filter(fn (array $entry): bool => $entry['status'] !== null)->keyBy('student_id');
        if ($entries->isEmpty()) {
            return 0;
        }

        $changed = DB::transaction(function () use ($tenant, $date, $session, $entries, $markedBy, $origin): array {
            $ids = $entries->keys()->map(fn (mixed $value): int => (int) $value)->sort()->values()->all();
            // Two people marking the same student wait for each other, whatever class he is in by now.
            Student::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->pluck('id');
            $existing = Attendance::query()->whereIn('student_id', $ids)->whereDate('date', $date)->where('session', $session)
                ->orderBy('id')->get()->keyBy('student_id');

            return $this->write(Attendance::class, StudentAttendanceHistory::class, 'student_id', $tenant, $date, $session,
                $entries, $existing, $this->leave->ofStudents($ids, $date), $markedBy, $origin,
                fn (array $entry): array => ['class_id' => $entry['class_id'], 'section_id' => $entry['section_id'] ?? null],
                fn (array $entry, ?Attendance $record): array => ['class_id' => $record->class_id ?? $entry['class_id']]);
        });

        if ($changed !== []) {
            EvaluateAttendanceAlerts::dispatch((int) $tenant->id, $changed, $date, $session)->afterCommit();
        }

        return count($changed);
    }

    public function removeStudentAttendance(Attendance $attendance, int $by, ?string $reason = null): void
    {
        DB::transaction(function () use ($attendance, $by, $reason): void {
            StudentAttendanceHistory::create([
                'student_id' => $attendance->student_id, 'class_id' => $attendance->class_id, 'date' => $attendance->date->toDateString(),
                'session' => $attendance->session, 'previous_status' => $attendance->status, 'new_status' => 'removed',
                'reason' => $reason, 'source' => 'manual', 'changed_by' => $by,
            ]);
            $attendance->delete();
        });
    }

    // ── Staff ───────────────────────────────────────────────────────────────

    /**
     * The same for teachers and staff.
     *
     * @param  array<int, array{user_id: int, status: string|null, note?: string|null, check_in?: string|null, check_out?: string|null, role_snapshot?: string|null}>  $entries
     * @param  Origin  $origin
     */
    public function saveStaffAttendance(Tenant $tenant, string $date, string $session, array $entries, int $markedBy, array $origin = []): int
    {
        $entries = collect($entries)->filter(fn (array $entry): bool => $entry['status'] !== null)->keyBy('user_id');
        if ($entries->isEmpty()) {
            return 0;
        }

        return count(DB::transaction(function () use ($tenant, $date, $session, $entries, $markedBy, $origin): array {
            $ids = $entries->keys()->map(fn (mixed $value): int => (int) $value)->sort()->values()->all();
            $roles = PlatformDatabase::table('tenant_user')->where('tenant_id', $tenant->id)->whereIn('user_id', $ids)->orderBy('user_id')
                ->lockForUpdate()->pluck('role', 'user_id');
            $existing = StaffAttendance::query()->whereIn('user_id', $ids)->whereDate('date', $date)->where('session', $session)->get()->keyBy('user_id');

            return $this->write(StaffAttendance::class, StaffAttendanceHistory::class, 'user_id', $tenant, $date, $session,
                $entries, $existing, $this->leave->ofStaff($ids, $date), $markedBy, $origin,
                // The role of the day, so that reports stay right after a promotion.
                fn (array $entry): array => ['role_snapshot' => $roles->get($entry['user_id'])],
                fn (): array => []);
        }));
    }

    public function removeStaffAttendance(StaffAttendance $attendance, int $by, ?string $reason = null): void
    {
        DB::transaction(function () use ($attendance, $by, $reason): void {
            StaffAttendanceHistory::create([
                'user_id' => $attendance->user_id, 'date' => $attendance->date->toDateString(), 'session' => $attendance->session,
                'previous_status' => $attendance->status, 'new_status' => 'removed', 'reason' => $reason, 'source' => 'manual', 'changed_by' => $by,
            ]);
            $attendance->delete();
        });
    }

    /**
     * @template TRecord of Attendance|StaffAttendance
     *
     * @param  class-string<TRecord>  $model
     * @param  class-string<StudentAttendanceHistory|StaffAttendanceHistory>  $history
     * @param  Collection<int, array<string, mixed>>  $entries
     * @param  Collection<int, TRecord>  $existing
     * @param  array<int, int>  $leave
     * @param  Origin  $origin
     * @param  \Closure(array<string, mixed>): array<string, mixed>  $forNew
     * @param  \Closure(array<string, mixed>, TRecord|null): array<string, mixed>  $forHistory
     * @return list<int> The people whose record is new or changed.
     */
    private function write(string $model, string $history, string $person, Tenant $tenant, string $date, string $session, Collection $entries, Collection $existing, array $leave, int $markedBy, array $origin, \Closure $forNew, \Closure $forHistory): array
    {
        $now = now();
        $source = $origin['source'] ?? 'manual';
        [$new, $log, $changed] = [[], [], []];

        foreach ($entries as $id => $entry) {
            $record = $existing->get($id);
            if ($record !== null && ($origin['keep_existing'] ?? false)) {
                continue;
            }
            $leaveId = $origin['leave_request_id'] ?? $leave[$id] ?? null;
            $status = $entry['status'] === 'absent' && $leaveId !== null && ! ($origin['allow_absent'] ?? false) ? 'leave' : $entry['status'];
            $values = ['status' => $status, 'leave_request_id' => in_array($status, ['leave', 'excused'], true) ? $leaveId : null];
            foreach (self::OPTIONAL as $field) {
                if (array_key_exists($field, $entry)) {
                    $values[$field] = $entry[$field];
                }
            }

            if ($record === null) {
                $new[] = [
                    'tenant_id' => $tenant->id, $person => $id, 'date' => $date, 'session' => $session, ...$forNew($entry),
                    ...array_fill_keys(self::OPTIONAL, null), ...$values, 'source' => $source,
                    'marked_by' => $markedBy, 'marked_at' => $origin['marked_at'] ?? $now, 'created_at' => $now, 'updated_at' => $now,
                ];
                $before = [];
            } else {
                $before = [
                    'status' => $record->status, 'leave_request_id' => $record->leave_request_id, 'note' => $record->note,
                    'check_in' => self::time($record->check_in), 'check_out' => self::time($record->check_out),
                ];
                $different = array_filter($values, fn (mixed $value, string $field): bool => $value !== $before[$field], ARRAY_FILTER_USE_BOTH);
                if ($different === []) {
                    continue;
                }
                $record->fill([...$different, 'source' => $source, 'marked_by' => $markedBy, 'marked_at' => $origin['marked_at'] ?? $now])->save();
            }

            $changed[] = (int) $id;
            $details = [];
            foreach (self::OPTIONAL as $field) {
                $was = $before[$field] ?? null;
                if (array_key_exists($field, $values) && $values[$field] !== $was) {
                    $details[$field] = [$was, $values[$field]];
                }
            }
            $log[] = [
                'tenant_id' => $tenant->id, $person => $id, ...$forHistory($entry, $record), 'date' => $date, 'session' => $session,
                'previous_status' => $before['status'] ?? null, 'new_status' => $status, 'reason' => $origin['reason'] ?? null,
                'source' => $source, 'details' => $details === [] ? null : json_encode($details, JSON_UNESCAPED_UNICODE),
                'correction_id' => $origin['correction_id'] ?? null, 'leave_request_id' => $values['leave_request_id'],
                'changed_by' => $markedBy, 'created_at' => $now, 'updated_at' => $now,
            ];
        }

        foreach (array_chunk($new, 200) as $rows) {
            $model::query()->toBase()->insert($rows);
        }
        foreach (array_chunk($log, 200) as $rows) {
            $history::query()->toBase()->insert($rows);
        }

        return $changed;
    }

    /** "08:30:00" from the database and "08:30" from a form are the same time. */
    private static function time(?string $time): ?string
    {
        return $time === null ? null : substr($time, 0, 5);
    }

    // ── Summaries ────────────────────────────────────────────────────────────

    /**
     * @param  Collection<int, string|null>  $statuses
     * @return array{total:int, marked:int, unmarked:int, present:int, absent:int, late:int, half_day:int, leave:int, excused:int, percentage:float|null}
     */
    public function summarize(Collection $statuses): array
    {
        $counts = $statuses->filter()->countBy();
        $of = fn (string $status): int => (int) $counts->get($status, 0);

        return [
            'total' => $statuses->count(),
            'marked' => (int) $counts->sum(),
            'unmarked' => $statuses->count() - (int) $counts->sum(),
            'present' => $of('present'),
            'absent' => $of('absent'),
            'late' => $of('late'),
            'half_day' => $of('half_day'),
            'leave' => $of('leave'),
            'excused' => $of('excused'),
            'percentage' => Rate::here($counts->all()),
        ];
    }
}

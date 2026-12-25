<?php

namespace App\Services\Attendance;

use App\Models\Attendance;
use App\Models\AttendanceCorrection;
use App\Models\StaffAttendance;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AttendanceService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Asking for a change of saved attendance, and answering it. Callers authorise. */
class Corrections
{
    public function __construct(private readonly AttendanceService $attendance, private readonly SessionClock $clock) {}

    /** @param array{date: string, session: string, requested_status: string, check_in?: string|null, check_out?: string|null, reason: string} $data */
    public function ask(User $by, Student|User $person, array $data): AttendanceCorrection
    {
        if ($data['date'] > $this->clock->today()) {
            throw ValidationException::withMessages(['date' => __('Attendance cannot be saved for a day that has not come yet.')]);
        }

        return DB::transaction(function () use ($by, $person, $data): AttendanceCorrection {
            // Two clicks must not ask twice.
            $person->newQuery()->whereKey($person->getKey())->lockForUpdate()->first();
            $column = $person instanceof Student ? 'student_id' : 'user_id';
            if (Days::between(AttendanceCorrection::query(), 'date', $data['date'], $data['date'])->where($column, $person->id)
                ->where('session', $data['session'])->where('status', 'pending')->exists()) {
                throw ValidationException::withMessages(['reason' => __('A correction for this day and session is already waiting for an answer.')]);
            }
            $record = $this->record($person, $data['date'], $data['session']);
            $same = $record !== null && $record->status === $data['requested_status']
                && (! isset($data['check_in']) || $data['check_in'] === substr((string) $record->check_in, 0, 5))
                && (! isset($data['check_out']) || $data['check_out'] === substr((string) $record->check_out, 0, 5));
            if ($same) {
                throw ValidationException::withMessages(['requested_status' => __('This is already saved. Choose what should change.')]);
            }

            return AttendanceCorrection::query()->create([
                ...$data, $column => $person->id, 'requested_by' => $by->id, 'current_status' => $record?->status,
                'class_id' => $person instanceof Student ? ($record instanceof Attendance ? $record->class_id : $person->class_id) : null,
            ]);
        });
    }

    public function answer(Tenant $tenant, AttendanceCorrection $correction, User $by, bool $approve, ?string $note): void
    {
        DB::transaction(function () use ($tenant, $correction, $by, $approve, $note): void {
            $waiting = AttendanceCorrection::query()->whereKey($correction->id)->where('status', 'pending')->lockForUpdate()->first();
            if ($waiting === null) {
                throw ValidationException::withMessages(['message' => __('This correction has already been answered.')]);
            }
            $waiting->update(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note]);
            if (! $approve) {
                return;
            }

            $date = $waiting->date->toDateString();
            $entry = [
                'status' => $waiting->requested_status,
                ...($waiting->check_in === null ? [] : ['check_in' => substr($waiting->check_in, 0, 5)]),
                ...($waiting->check_out === null ? [] : ['check_out' => substr($waiting->check_out, 0, 5)]),
            ];
            // "Absent" was asked for and approved by a person, so leave does not turn it around.
            $origin = ['source' => 'correction', 'reason' => $waiting->reason, 'correction_id' => $waiting->id, 'allow_absent' => true];
            if ($waiting->user_id !== null) {
                $this->attendance->saveStaffAttendance($tenant, $date, $waiting->session, [['user_id' => $waiting->user_id, ...$entry]], $by->id, $origin);

                return;
            }
            $student = $waiting->student;
            $classId = $waiting->class_id ?? $student?->class_id;
            if ($student === null || $classId === null) {
                throw ValidationException::withMessages(['message' => __('This student is no longer in a class.')]);
            }
            $this->attendance->saveStudentAttendance($tenant, $date, $waiting->session, [[
                'student_id' => $student->id, 'class_id' => $classId, 'section_id' => $student->class_id === $classId ? $student->section_id : null, ...$entry,
            ]], $by->id, $origin);
        });
    }

    private function record(Student|User $person, string $date, string $session): Attendance|StaffAttendance|null
    {
        return $person instanceof Student
            ? Days::between(Attendance::query(), 'date', $date, $date)->where('student_id', $person->id)->where('session', $session)->first()
            : Days::between(StaffAttendance::query(), 'date', $date, $date)->where('user_id', $person->id)->where('session', $session)->first();
    }
}

<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AttendanceSubmission;
use App\Models\LeaveRequest;
use App\Models\StaffAttendance;
use App\Models\StaffAttendanceHistory;
use App\Models\Student;
use App\Models\StudentAttendanceHistory;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Attendance\Days;
use App\Services\Attendance\LeaveNews;
use App\Support\SafeOriginalFilename;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Leave of students and of staff: asking, taking back, and what an answer means for attendance. */
class LeaveRequestService
{
    public function __construct(private readonly AttendanceService $attendance, private readonly TenantContext $context) {}

    /** @param array<string, mixed> $data from_date, to_date, reason and perhaps remarks and a document, already validated */
    public function ask(Student $student, User $user, array $data): LeaveRequest
    {
        return $this->create($student, ['student_id' => $student->id], $user, $data);
    }

    /**
     * A teacher or staff member asks for leave.
     *
     * @param  array<string, mixed>  $data
     */
    public function askForStaff(User $person, User $by, array $data): LeaveRequest
    {
        return $this->create($person, ['user_id' => $person->id], $by, $data);
    }

    /** Only a request nobody has answered can be taken back. */
    public function withdraw(LeaveRequest $leave): void
    {
        $removed = LeaveRequest::query()->whereKey($leave->id)->where('status', 'pending')->delete();

        if ($removed === 0) {
            throw ValidationException::withMessages(['message' => __('This leave has already been answered.')]);
        }
        if ($leave->document_path !== null) {
            Storage::disk('private')->delete($leave->document_path);
        }
    }

    /**
     * An answer writes no attendance of its own. Approving turns absences that
     * are already saved on those days into leave; refusing it afterwards turns
     * exactly those back. A register that was already handed in stays as it is
     * unless $handedIn says that this person corrects it knowingly.
     *
     * @return array{changed: int, left: int, handed_in: int} Records changed, records that still say leave, and absences in registers that were left alone.
     */
    public function answer(Tenant $tenant, LeaveRequest $leave, User $by, string $status, ?string $note, bool $handedIn = false): array
    {
        return DB::transaction(function () use ($tenant, $leave, $by, $status, $note, $handedIn): array {
            $current = LeaveRequest::query()->whereKey($leave->id)->lockForUpdate()->firstOrFail();
            $was = $current->status;
            $current->update(['status' => $status, 'decision_note' => $note, 'decided_by' => $by->id, 'decided_at' => now()]);
            if ($was !== $status) {
                DB::afterCommit(fn () => app(LeaveNews::class)->answered($current->load(['student', 'user']), $by));
            }

            return match (true) {
                $status === 'approved' && ($was !== 'approved' || $handedIn) => ['left' => 0, ...$this->excuse($tenant, $current, $by, $handedIn)],
                $status !== 'approved' && $was === 'approved' => ['handed_in' => 0, ...$this->takeBack($tenant, $current, $by)],
                default => ['changed' => 0, 'left' => 0, 'handed_in' => 0],
            };
        });
    }

    /** Absences of these days that are in a register somebody handed in. */
    public function handedIn(LeaveRequest $leave): int
    {
        return $this->records($leave)->where('status', 'absent')->get()->filter($this->isHandedIn(...))->count();
    }

    /** @return array{changed: int, handed_in: int} */
    private function excuse(Tenant $tenant, LeaveRequest $leave, User $by, bool $handedIn): array
    {
        [$closed, $open] = $this->records($leave)->where('status', 'absent')->get()->partition($this->isHandedIn(...));

        return [
            'changed' => $this->change($tenant, $leave, $by, $open, 'leave', __('Leave was approved'))
                + ($handedIn ? $this->change($tenant, $leave, $by, $closed, 'leave', __('Leave was approved after the register was handed in')) : 0),
            'handed_in' => $handedIn ? 0 : $closed->count(),
        ];
    }

    private function isHandedIn(Attendance|StaffAttendance $record): bool
    {
        // Staff have no register that is handed in.
        return $record instanceof Attendance && Days::between(AttendanceSubmission::query(), 'date', $record->date->toDateString(), $record->date->toDateString())
            ->where('class_id', $record->class_id)->where('session', $record->session)->whereIn('section_key', array_unique([0, (int) $record->section_id]))->exists();
    }

    /** @return array{changed: int, left: int} */
    private function takeBack(Tenant $tenant, LeaveRequest $leave, User $by): array
    {
        $linked = $this->records($leave)->where('leave_request_id', $leave->id)->get();
        // Only what the approval itself had changed from absent.
        $history = ($leave->user_id === null ? StudentAttendanceHistory::query() : StaffAttendanceHistory::query())
            ->where('leave_request_id', $leave->id)->where('source', 'leave')->where('previous_status', 'absent')->get()
            ->map(fn (StudentAttendanceHistory|StaffAttendanceHistory $row): string => $row->date->toDateString().$row->session);
        $back = $linked->filter(fn (Attendance|StaffAttendance $record): bool => $history->contains($record->date->toDateString().$record->session));

        return [
            'changed' => $this->change($tenant, $leave, $by, $back, 'absent', __('Leave was refused')),
            'left' => $linked->count() - $back->count(),
        ];
    }

    /** @param iterable<int, Attendance|StaffAttendance> $records */
    private function change(Tenant $tenant, LeaveRequest $leave, User $by, iterable $records, string $status, string $reason): int
    {
        $changed = 0;
        $origin = ['source' => 'leave', 'reason' => $reason, 'leave_request_id' => $leave->id, 'allow_absent' => true];
        foreach ($records as $record) {
            $date = $record->date->toDateString();
            $changed += $record instanceof Attendance
                ? $this->attendance->saveStudentAttendance($tenant, $date, $record->session, [['student_id' => $record->student_id, 'class_id' => $record->class_id, 'section_id' => $record->section_id, 'status' => $status]], $by->id, $origin)
                : $this->attendance->saveStaffAttendance($tenant, $date, $record->session, [['user_id' => $record->user_id, 'status' => $status]], $by->id, $origin);
        }

        return $changed;
    }

    /** @return Builder<covariant Attendance|StaffAttendance> */
    private function records(LeaveRequest $leave): Builder
    {
        $query = $leave->user_id === null
            ? Attendance::query()->where('student_id', $leave->student_id)
            : StaffAttendance::query()->where('user_id', $leave->user_id);

        return Days::between($query, 'date', $leave->from_date->toDateString(), $leave->to_date->toDateString());
    }

    /**
     * @param  array<string, int>  $for
     * @param  array<string, mixed>  $data
     */
    private function create(Student|User $person, array $for, User $by, array $data): LeaveRequest
    {
        $document = $data['document'] ?? null;
        unset($data['document']);

        return DB::transaction(function () use ($person, $for, $by, $data, $document): LeaveRequest {
            // A double click, or both parents at once, must not ask twice.
            $person->newQuery()->whereKey($person->getKey())->lockForUpdate()->first();

            $overlaps = LeaveRequest::query()->where($for)
                ->whereIn('status', ['pending', 'approved'])
                ->whereDate('from_date', '<=', $data['to_date'])
                ->whereDate('to_date', '>=', $data['from_date'])
                ->exists();
            if ($overlaps) {
                throw ValidationException::withMessages(['from_date' => __('Leave has already been asked for on these days.')]);
            }
            $file = $document instanceof UploadedFile ? [
                'document_path' => $document->store("tenants/{$this->context->current()?->getKey()}/leave", 'private'),
                'document_name' => mb_substr(SafeOriginalFilename::fromUpload($document), -150),
            ] : [];

            $leave = LeaveRequest::query()->create([...$data, ...$for, ...$file, 'requested_by' => $by->id]);
            DB::afterCommit(fn () => app(LeaveNews::class)->asked($leave->load(['student', 'user']), $by));

            return $leave;
        });
    }
}

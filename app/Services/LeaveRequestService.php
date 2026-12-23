<?php

namespace App\Services;

use App\Models\LeaveRequest;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LeaveRequestService
{
    /** @param array<string, mixed> $data from_date, to_date and reason, already validated */
    public function ask(Student $student, User $user, array $data): LeaveRequest
    {
        return DB::transaction(function () use ($student, $user, $data): LeaveRequest {
            // A double click, or both parents at once, must not ask twice.
            Student::query()->whereKey($student->id)->lockForUpdate()->first();

            $overlaps = LeaveRequest::query()->where('student_id', $student->id)
                ->whereIn('status', ['pending', 'approved'])
                ->whereDate('from_date', '<=', $data['to_date'])
                ->whereDate('to_date', '>=', $data['from_date'])
                ->exists();
            if ($overlaps) {
                throw ValidationException::withMessages(['from_date' => __('Leave has already been asked for on these days.')]);
            }

            return LeaveRequest::query()->create([...$data, 'student_id' => $student->id, 'requested_by' => $user->id]);
        });
    }

    /** Only a request nobody has answered can be taken back. */
    public function withdraw(LeaveRequest $leave): void
    {
        $removed = LeaveRequest::query()->whereKey($leave->id)->where('status', 'pending')->delete();

        if ($removed === 0) {
            throw ValidationException::withMessages(['message' => __('This leave has already been answered.')]);
        }
    }
}

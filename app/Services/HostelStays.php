<?php

namespace App\Services;

use App\Models\Hostel;
use App\Models\HostelResidency;
use App\Models\HostelRoom;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Moving students into, between and out of rooms. A stay is never edited or
 * removed: it is ended, and a move starts a new one. Days are Y-m-d text.
 */
class HostelStays
{
    public function place(Student $student, HostelRoom $room, string $day, User $by): HostelResidency
    {
        return DB::transaction(function () use ($student, $room, $day, $by): HostelResidency {
            [$room, $hostel] = $this->lockRoom($room);
            $this->fits($student, $hostel);
            if ($student->status !== 'active') {
                $this->fail('student_id', __('Only an active student can be given a bed.'));
            }
            if (HostelResidency::query()->current()->where('student_id', $student->id)->exists()) {
                $this->fail('student_id', __('This student already lives in a hostel.'));
            }
            $lastLeft = HostelResidency::query()->where('student_id', $student->id)->max('left_on');
            if ($lastLeft !== null && $day < substr((string) $lastLeft, 0, 10)) {
                $this->fail('joined_on', __('This day is before the student left their last room.'));
            }
            $this->free($room);

            return $this->start($student->id, $room, $day, $by);
        });
    }

    /** To another room of the same hostel. */
    public function move(HostelResidency $stay, HostelRoom $to, string $day, User $by): void
    {
        DB::transaction(function () use ($stay, $to, $day, $by): void {
            [$to] = $this->lockRoom($to);
            $stay = $this->lockCurrent($stay);
            if ($to->hostel_id !== $stay->hostel_id) {
                $this->fail('room_id', __('Choose a room of the same hostel.'));
            }
            if ($to->id === $stay->room_id) {
                $this->fail('room_id', __('The student is already in this room.'));
            }
            $this->free($to);
            $this->end($stay, $day, __('Moved to room :room', ['room' => $to->name]), $by, 'day');
            $this->start($stay->student_id, $to, $day, $by);
        });
    }

    public function leave(HostelResidency $stay, string $day, ?string $reason, User $by): void
    {
        DB::transaction(function () use ($stay, $day, $reason, $by): void {
            $this->end($this->lockCurrent($stay), $day, $reason, $by, 'left_on');
        });
    }

    /** A hostel takes boys or girls, and a hostel of a branch takes that branch only. */
    public function fits(Student $student, Hostel $hostel): void
    {
        if ($student->gender !== $hostel->gender) {
            $this->fail('student_id', __('This hostel is not for students of this gender.'));
        }
        if ($hostel->branch_id !== null && (int) $student->branch_id !== $hostel->branch_id) {
            $this->fail('student_id', __('This student belongs to another branch.'));
        }
    }

    /**
     * The room, locked so two people cannot take its last bed.
     *
     * @return array{HostelRoom, Hostel}
     */
    private function lockRoom(HostelRoom $room): array
    {
        $room = HostelRoom::query()->whereKey($room->id)->lockForUpdate()->firstOrFail();
        $hostel = Hostel::query()->findOrFail($room->hostel_id);
        if (! $hostel->is_active) {
            $this->fail('room_id', __('This hostel is closed.'));
        }

        return [$room, $hostel];
    }

    private function lockCurrent(HostelResidency $stay): HostelResidency
    {
        $stay = HostelResidency::query()->whereKey($stay->id)->lockForUpdate()->firstOrFail();
        if ($stay->left_on !== null) {
            $this->fail('message', __('This stay has already ended.'));
        }

        return $stay;
    }

    private function free(HostelRoom $room): void
    {
        if (HostelResidency::query()->current()->where('room_id', $room->id)->count() >= $room->beds) {
            $this->fail('room_id', __('This room has no free bed.'));
        }
    }

    private function start(int $studentId, HostelRoom $room, string $day, User $by): HostelResidency
    {
        try {
            return HostelResidency::create([
                'hostel_id' => $room->hostel_id,
                'room_id' => $room->id,
                'student_id' => $studentId,
                'joined_on' => $day,
                'current_key' => $studentId,
                'recorded_by_name' => $by->name,
            ]);
        } catch (UniqueConstraintViolationException) {
            $this->fail('student_id', __('This student already lives in a hostel.'));
        }
    }

    private function end(HostelResidency $stay, string $day, ?string $reason, User $by, string $field): void
    {
        if ($day < substr($stay->joined_on, 0, 10)) {
            $this->fail($field, __('This day is before the student moved in.'));
        }
        $stay->forceFill(['left_on' => $day, 'left_reason' => $reason, 'current_key' => null, 'ended_by_name' => $by->name])->save();
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}

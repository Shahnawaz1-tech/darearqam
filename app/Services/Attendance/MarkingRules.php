<?php

namespace App\Services\Attendance;

use App\Models\Attendance;
use App\Models\AttendanceSubmission;
use App\Models\StaffAttendance;
use App\Models\User;
use App\Services\Syllabus\TeachingCalendar;
use Illuminate\Validation\ValidationException;

/** Until when a register may be changed, and by whom. Policies decide about the person; this decides about the day. */
class MarkingRules
{
    public function __construct(private readonly AttendanceSettings $settings, private readonly SessionClock $clock) {}

    /** Why this person may not save attendance of that day, or null. */
    public function refusal(User $user, string $date, ?int $branchId = null): ?string
    {
        $rules = $this->settings->all();
        $today = $this->clock->today();
        if ($date > $today) {
            return (string) __('Attendance cannot be saved for a day that has not come yet.');
        }
        if ($rules['block_off_days'] && ($holiday = $this->clock->dayOff($date, $branchId)) !== null) {
            return $holiday === ''
                ? (string) __('This is the weekly day off. Attendance is closed.')
                : (string) __('Attendance is closed on this day: :holiday.', ['holiday' => $holiday]);
        }
        $limit = $this->isOffice($user) ? $rules['office_edit_days'] : $rules['teacher_edit_days'];
        if ($limit !== null && $date < TeachingCalendar::day($today)->subDays($limit)->toDateString()) {
            return $this->isOffice($user) || ! $rules['teacher_corrections']
                ? (string) __('The time to change attendance of this day has passed.')
                : (string) __('The time to change attendance of this day has passed. Ask for a correction instead.');
        }

        return null;
    }

    /** A teacher cannot change a register that is handed in, if the madrasa locks it. */
    public function isLocked(User $user, int $classId, ?int $sectionId, string $date, string $session): bool
    {
        return ! $this->isOffice($user) && $this->settings->all()['lock_after_submit']
            && Days::between(AttendanceSubmission::query(), 'date', $date, $date)->where('class_id', $classId)
                ->where('session', $session)->whereIn('section_key', array_unique([0, $sectionId ?? 0]))->exists();
    }

    public function check(User $user, string $date, ?int $branchId = null): void
    {
        $refusal = $this->refusal($user, $date, $branchId);
        if ($refusal !== null) {
            throw ValidationException::withMessages(['date' => $refusal]);
        }
    }

    /**
     * The madrasa may ask for a reason whenever a saved status is changed.
     *
     * @param  class-string<Attendance|StaffAttendance>  $model
     * @param  array<int, array<string, mixed>>  $entries
     */
    public function checkReason(string $model, string $person, array $entries, string $date, string $session, ?string $reason): void
    {
        if (! $this->settings->all()['reason_required'] || trim((string) $reason) !== '') {
            return;
        }
        $saved = Days::between($model::query(), 'date', $date, $date)->where('session', $session)
            ->whereIn($person, array_column($entries, $person))->pluck('status', $person);
        foreach ($entries as $entry) {
            if ($entry['status'] !== null && $saved->has($entry[$person]) && $saved->get($entry[$person]) !== $entry['status']) {
                throw ValidationException::withMessages(['reason' => __('Write why the saved attendance is changed.')]);
            }
        }
    }

    public function isOffice(User $user): bool
    {
        return $user->isMadrasaAdmin() || $user->isBranchAdmin();
    }
}

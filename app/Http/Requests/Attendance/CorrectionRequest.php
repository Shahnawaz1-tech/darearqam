<?php

namespace App\Http\Requests\Attendance;

use App\Http\Requests\Admin\Academics\AcademicRequest;
use App\Services\Attendance\AttendanceSettings;
use Illuminate\Validation\Rule;

/** What should be changed. Whom it may be asked for is decided by the controller. */
class CorrectionRequest extends AcademicRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'student_id' => ['nullable', 'integer'],
            'user_id' => ['nullable', 'integer'],
            'date' => ['required', 'date_format:Y-m-d'],
            'session' => ['required', Rule::in(array_keys(app(AttendanceSettings::class)->names()))],
            'requested_status' => ['required', Rule::in(AttendanceSettings::STATUSES)],
            'check_in' => ['nullable', 'date_format:H:i'],
            'check_out' => ['nullable', 'date_format:H:i', Rule::when($this->filled('check_in'), 'after:check_in')],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ];
    }

    /** @return array{date: string, session: string, requested_status: string, check_in?: string|null, check_out?: string|null, reason: string} */
    public function change(): array
    {
        /** @var array{date: string, session: string, requested_status: string, check_in?: string|null, check_out?: string|null, reason: string} $change */
        $change = $this->safe()->except(['student_id', 'user_id']);

        return $change;
    }
}

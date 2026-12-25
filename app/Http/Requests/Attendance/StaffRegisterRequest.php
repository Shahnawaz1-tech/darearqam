<?php

namespace App\Http\Requests\Attendance;

use App\Http\Requests\Admin\Academics\AcademicRequest;
use App\Models\StaffAttendance;
use App\Models\User;
use App\Services\Attendance\AttendanceSettings;
use App\Services\Attendance\Register;
use App\Services\Attendance\SessionClock;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** The register of teachers and staff, for the whole madrasa or the branch of a branch admin. */
class StaffRegisterRequest extends AcademicRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->can('create', StaffAttendance::class)
            && ($user->isMadrasaAdmin() || app(StudentAccess::class)->authorizedBranchId($user) !== null);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d'],
            'session' => ['nullable', Rule::in(app(AttendanceSettings::class)->keys())],
            'attendance' => ['required', 'array', 'min:1', 'max:500'],
            'attendance.*.user_id' => ['required', 'integer', 'distinct'],
            'attendance.*.status' => ['nullable', Rule::in(AttendanceSettings::STATUSES)],
            'attendance.*.note' => ['nullable', 'string', 'max:200'],
            'attendance.*.check_in' => ['nullable', 'date_format:H:i'],
            'attendance.*.check_out' => ['nullable', 'date_format:H:i'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $tenant = app(TenantContext::class)->current();
            $user = $this->user();
            if ($tenant === null || ! $user instanceof User || $validator->errors()->isNotEmpty()) {
                return;
            }
            $entries = array_filter((array) $this->input('attendance', []), is_array(...));
            $known = Register::people($tenant, branchId: app(StudentAccess::class)->branchLimit($user))
                ->whereIn('users.id', array_column($entries, 'user_id'))->pluck('users.id');
            foreach ($entries as $index => $entry) {
                if (! $known->contains((int) $entry['user_id'])) {
                    $validator->errors()->add("attendance.{$index}.user_id", __('This person is not a teacher or staff member here.'));
                }
                if (isset($entry['check_in'], $entry['check_out']) && $entry['check_out'] < $entry['check_in']) {
                    $validator->errors()->add("attendance.{$index}.check_out", __('Nobody can leave before they came.'));
                }
            }
        }];
    }

    public function attendanceSession(): string
    {
        return $this->input('session') ?? app(SessionClock::class)->current()['key'] ?? AttendanceSettings::LEGACY;
    }
}

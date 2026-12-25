<?php

namespace App\Http\Requests\Attendance;

use App\Http\Requests\Admin\Academics\AcademicRequest;
use App\Models\Attendance;
use App\Models\StaffAttendance;
use App\Models\User;
use App\Services\Attendance\AttendanceSettings;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SettingsRequest extends AcademicRequest
{
    private const SWITCHES = [
        'block_off_days', 'lock_after_submit', 'bulk_absent', 'teacher_corrections', 'reason_required',
        'scan_students', 'scan_staff', 'scan_after_close', 'leave_in_percentage', 'offline_enabled',
    ];

    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->isMadrasaAdmin();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'sessions' => ['required', 'array', 'min:1', 'max:8'],
            // New sessions come without a key and get one here.
            'sessions.*.key' => ['nullable', 'string', 'distinct', Rule::in(array_column(app(AttendanceSettings::class)->all()['sessions'], 'key'))],
            'sessions.*.name' => ['nullable', 'string', 'max:40', 'required_without:sessions.*.key'],
            'sessions.*.starts' => ['nullable', 'date_format:H:i', 'required_with:sessions.*.ends'],
            'sessions.*.ends' => ['nullable', 'date_format:H:i', 'required_with:sessions.*.starts', 'after:sessions.*.starts'],
            'sessions.*.is_active' => ['required', 'boolean'],
            'sessions.*.class_ids' => ['present', 'array'],
            'sessions.*.class_ids.*' => ['integer', $this->ours('classes')],
            'working_days' => ['required', 'array', 'min:1'],
            'working_days.*' => ['integer', 'between:0,6', 'distinct'],
            ...array_fill_keys(self::SWITCHES, ['required', 'boolean']),
            'open_before' => ['required', 'integer', 'between:0,600'],
            'late_after' => ['required', 'integer', 'between:0,240'],
            'half_day_after' => ['nullable', 'integer', 'between:1,600', 'gt:late_after'],
            'early_leave' => ['required', 'integer', 'between:0,240'],
            'half_day_before' => ['nullable', 'integer', 'between:1,600', 'gt:early_leave'],
            'submit_by' => ['nullable', 'integer', 'between:5,1440'],
            'teacher_edit_days' => ['required', 'integer', 'between:0,365'],
            'office_edit_days' => ['nullable', 'integer', 'between:0,3650'],
            'unmarked' => ['required', Rule::in(AttendanceSettings::UNMARKED)],
            'offline_days' => ['required', 'integer', 'between:1,60'],
            'offline_device_days' => ['required', 'integer', 'between:1,90'],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $active = array_filter((array) $this->input('sessions'), fn (array $session): bool => (bool) $session['is_active']);
            if ($active === []) {
                $validator->errors()->add('sessions', __('At least one session must be in use.'));
            }
            foreach ($active as $index => $one) {
                foreach ($active as $other => $two) {
                    $share = $one['class_ids'] === [] || $two['class_ids'] === [] || array_intersect($one['class_ids'], $two['class_ids']) !== [];
                    if ($other > $index && $share && isset($one['starts'], $two['starts']) && $one['starts'] < $two['ends'] && $two['starts'] < $one['ends']) {
                        $validator->errors()->add("sessions.{$other}.starts", __('These hours overlap with another session of the same classes.'));
                    }
                }
            }
        }];
    }

    /** @return array<string, mixed> */
    public function settings(): array
    {
        $data = $this->validated();
        $saved = app(AttendanceSettings::class)->all()['sessions'];
        $taken = array_column($saved, 'key');
        $sessions = [];
        foreach ($data['sessions'] as $session) {
            $key = $session['key'] ?? null;
            for ($number = 1; $key === null; $number++) {
                $key = in_array("session_{$number}", $taken, true) ? null : "session_{$number}";
            }
            $taken[] = $key;
            $sessions[] = [
                'key' => $key, 'name' => trim((string) ($session['name'] ?? '')), 'starts' => $session['starts'] ?? null, 'ends' => $session['ends'] ?? null,
                'is_active' => (bool) $session['is_active'], 'class_ids' => array_values(array_map(intval(...), $session['class_ids'])),
            ];
        }
        // A session with records stays known, or its old attendance would lose its name.
        foreach ($saved as $session) {
            if (! in_array($session['key'], array_column($sessions, 'key'), true)
                && (Attendance::query()->where('session', $session['key'])->exists() || StaffAttendance::query()->where('session', $session['key'])->exists())) {
                $sessions[] = [...$session, 'is_active' => false];
            }
        }

        return [
            ...$data,
            'sessions' => $sessions,
            'working_days' => array_values(array_map(intval(...), $data['working_days'])),
            ...array_map(boolval(...), array_intersect_key($data, array_flip(self::SWITCHES))),
        ];
    }
}

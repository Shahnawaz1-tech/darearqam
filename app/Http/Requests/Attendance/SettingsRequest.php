<?php

namespace App\Http\Requests\Attendance;

use App\Http\Requests\Admin\Academics\AcademicRequest;
use App\Models\Attendance;
use App\Models\StaffAttendance;
use App\Models\StudentSection;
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

    /** These came later: a page that was open before does not send them, and they stay as they are. */
    private const LATER = ['remind_teachers', 'tell_missing', 'tell_submitted', 'leave_by_teachers'];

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
            'sessions.*.section_ids' => ['sometimes', 'array'],
            'sessions.*.section_ids.*' => ['integer', $this->ours('student_sections')],
            'sessions.*.remind_at' => ['nullable', 'date_format:H:i'],
            'working_days' => ['required', 'array', 'min:1'],
            'working_days.*' => ['integer', 'between:0,6', 'distinct'],
            ...array_fill_keys(self::SWITCHES, ['required', 'boolean']),
            ...array_fill_keys(self::LATER, ['sometimes', 'boolean']),
            'remind_after' => ['sometimes', 'integer', 'between:0,600'],
            'remind_every' => ['sometimes', 'integer', 'between:5,240'],
            'remind_times' => ['sometimes', 'integer', 'between:1,10'],
            'card_months' => ['sometimes', 'nullable', 'integer', 'between:1,120'],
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
            $classes = $this->sectionClasses();
            $active = array_filter((array) $this->input('sessions'), fn (array $session): bool => (bool) $session['is_active']);
            if ($active === []) {
                $validator->errors()->add('sessions', __('At least one session must be in use.'));
            }
            foreach ($active as $index => $one) {
                foreach ($active as $other => $two) {
                    if ($other > $index && self::meet($one, $two, $classes) && isset($one['starts'], $two['starts']) && $one['starts'] < $two['ends'] && $two['starts'] < $one['ends']) {
                        $validator->errors()->add("sessions.{$other}.starts", __('These hours overlap with another session of the same classes.'));
                    }
                }
            }
        }];
    }

    /** @return array<int, int> Section => class, of the sections that were chosen. */
    private function sectionClasses(): array
    {
        $ids = array_merge([], ...array_map(fn (mixed $session): array => (array) ($session['section_ids'] ?? []), array_values((array) $this->input('sessions'))));

        return $ids === [] ? [] : StudentSection::query()->whereKey($ids)->pluck('class_id', 'id')->map(fn (mixed $id): int => (int) $id)->all();
    }

    /**
     * Whether one student could be in both sessions.
     *
     * @param  array<string, mixed>  $one
     * @param  array<string, mixed>  $two
     * @param  array<int, int>  $classes
     */
    private static function meet(array $one, array $two, array $classes): bool
    {
        [$a, $b] = [array_map(intval(...), (array) $one['class_ids']), array_map(intval(...), (array) $two['class_ids'])];
        [$inA, $inB] = [array_map(intval(...), (array) ($one['section_ids'] ?? [])), array_map(intval(...), (array) ($two['section_ids'] ?? []))];
        $of = fn (array $sections): array => array_map(fn (int $id): int => $classes[$id] ?? 0, $sections);

        return ($a === [] && $inA === []) || ($b === [] && $inB === [])
            || array_intersect($a, [...$b, ...$of($inB)]) !== [] || array_intersect($b, $of($inA)) !== [] || array_intersect($inA, $inB) !== [];
    }

    /** @return array<string, mixed> */
    public function settings(): array
    {
        $data = $this->validated();
        $saved = app(AttendanceSettings::class)->all()['sessions'];
        $before = array_column($saved, null, 'key');
        $classes = $this->sectionClasses();
        $taken = array_keys($before);
        $sessions = [];
        foreach ($data['sessions'] as $session) {
            $key = $session['key'] ?? null;
            for ($number = 1; $key === null; $number++) {
                $key = in_array("session_{$number}", $taken, true) ? null : "session_{$number}";
            }
            $taken[] = $key;
            $classIds = array_values(array_map(intval(...), $session['class_ids']));
            // A section of a class that takes part as a whole says nothing more.
            $sections = array_values(array_unique(array_filter(array_map(intval(...), $session['section_ids'] ?? $before[$key]['section_ids'] ?? []),
                fn (int $id): bool => isset($session['section_ids']) ? ! in_array($classes[$id] ?? 0, $classIds, true) : true)));
            $sessions[] = [
                'key' => $key, 'name' => trim((string) ($session['name'] ?? '')), 'starts' => $session['starts'] ?? null, 'ends' => $session['ends'] ?? null,
                'remind_at' => array_key_exists('remind_at', $session) ? $session['remind_at'] : ($before[$key]['remind_at'] ?? null),
                'is_active' => (bool) $session['is_active'], 'class_ids' => $classIds, 'section_ids' => $sections,
                'section_classes' => isset($session['section_ids']) ? array_values(array_unique(array_map(fn (int $id): int => $classes[$id] ?? 0, $sections))) : ($before[$key]['section_classes'] ?? []),
            ];
        }
        // A session with records stays known, or its old attendance would lose its name.
        foreach ($saved as $session) {
            if (! in_array($session['key'], array_column($sessions, 'key'), true)
                && (Attendance::query()->where('session', $session['key'])->exists() || StaffAttendance::query()->where('session', $session['key'])->exists())) {
                $sessions[] = [...$session, 'is_active' => false];
            }
        }
        // In the order of the day, wherever they were added. Without any time the two usual ones keep their place, others come last.
        $at = fn (array $session): string => $session['starts'] ?? $session['remind_at'] ?? ['morning' => '08:00', 'evening' => '17:00'][$session['key']] ?? '99:99';
        usort($sessions, fn (array $one, array $two): int => $at($one) <=> $at($two));

        return [
            ...$data,
            'sessions' => $sessions,
            'working_days' => array_values(array_map(intval(...), $data['working_days'])),
            ...array_map(boolval(...), array_intersect_key($data, array_flip([...self::SWITCHES, ...self::LATER]))),
        ];
    }
}

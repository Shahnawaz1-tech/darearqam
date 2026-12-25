<?php

namespace App\Services\Attendance;

use App\Models\Tenant;
use App\Services\Syllabus\SyllabusSettings;
use App\Tenancy\TenantContext;

/**
 * How this madrasa takes attendance: its daily sessions, hours, deadlines and
 * who may change what. Read fresh from the open madrasa. Without saved settings
 * everything works as it did before there were any.
 *
 * @phpstan-type DaySession array{key: string, name: string, starts: string|null, ends: string|null, is_active: bool, class_ids: list<int>}
 * @phpstan-type Rules array{sessions: list<DaySession>, working_days: list<int>, block_off_days: bool, open_before: int, late_after: int, half_day_after: int|null, early_leave: int, half_day_before: int|null, submit_by: int|null, teacher_edit_days: int, office_edit_days: int|null, lock_after_submit: bool, unmarked: string, bulk_absent: bool, teacher_corrections: bool, reason_required: bool, scan_students: bool, scan_staff: bool, scan_after_close: bool, leave_in_percentage: bool, offline_enabled: bool, offline_days: int, offline_device_days: int}
 */
class AttendanceSettings
{
    public const STATUSES = ['present', 'absent', 'late', 'half_day', 'leave', 'excused'];

    /** The person was there, at least for a part of the session. */
    public const ATTENDED = ['present', 'late', 'half_day'];

    /** What happens to students nobody marked when a register is handed in. */
    public const UNMARKED = ['keep', 'block', 'absent'];

    /** Records from before there were sessions. Still read, and accepted from older phones. */
    public const LEGACY = 'daily';

    private const SESSIONS = [
        ['key' => 'morning', 'name' => '', 'starts' => null, 'ends' => null, 'is_active' => true, 'class_ids' => []],
        ['key' => 'evening', 'name' => '', 'starts' => null, 'ends' => null, 'is_active' => true, 'class_ids' => []],
    ];

    private const DEFAULTS = [
        // Whether attendance is refused on the weekly day off and on holidays.
        'block_off_days' => false,
        // Minutes. They count only for sessions with fixed hours.
        'open_before' => 60,
        'late_after' => 15,
        'half_day_after' => null,
        'early_leave' => 10,
        'half_day_before' => null,
        // Minutes after the start until the register should be in. Null: no deadline.
        'submit_by' => null,
        // How many days back a register may be changed. Null: no limit.
        'teacher_edit_days' => 7,
        'office_edit_days' => null,
        'lock_after_submit' => false,
        'unmarked' => 'keep',
        'bulk_absent' => false,
        'teacher_corrections' => true,
        'reason_required' => false,
        'scan_students' => true,
        'scan_staff' => true,
        'scan_after_close' => false,
        'leave_in_percentage' => true,
        'offline_enabled' => true,
        'offline_days' => 7,
        'offline_device_days' => 14,
    ];

    private const NULLABLE = ['half_day_after', 'half_day_before', 'submit_by', 'office_edit_days'];

    public function __construct(private readonly TenantContext $context, private readonly SyllabusSettings $syllabus) {}

    /** @return Rules */
    public function all(): array
    {
        $saved = $this->context->current()->attendance_settings ?? [];
        $rules = [
            'sessions' => $this->normalSessions((array) ($saved['sessions'] ?? self::SESSIONS)),
            // The week of the syllabus until attendance gets its own.
            'working_days' => array_map(intval(...), array_values((array) ($saved['working_days'] ?? $this->syllabus->all()['working_days']))),
        ];
        foreach (self::DEFAULTS as $key => $default) {
            $value = array_key_exists($key, $saved) ? $saved[$key] : $default;
            $rules[$key] = match (true) {
                $key === 'unmarked' => in_array($value, self::UNMARKED, true) ? $value : $default,
                is_bool($default) => (bool) $value,
                in_array($key, self::NULLABLE, true) => $value === null ? null : (int) $value,
                default => (int) $value,
            };
        }

        /** @var Rules $rules */
        return $rules;
    }

    /** @param array<string, mixed> $settings */
    public function save(Tenant $tenant, array $settings): void
    {
        $tenant->forceFill(['attendance_settings' => [...$this->all(), ...$settings]])->save();
    }

    /**
     * The sessions of a normal day, in order. With a class only those it takes part in.
     *
     * @return list<DaySession>
     */
    public function sessions(?int $classId = null): array
    {
        return array_values(array_filter($this->all()['sessions'], fn (array $session): bool => $session['is_active']
            && ($classId === null || $session['class_ids'] === [] || in_array($classId, $session['class_ids'], true))));
    }

    /** @return DaySession|null Also a session that is no longer used. */
    public function session(string $key): ?array
    {
        foreach ($this->all()['sessions'] as $session) {
            if ($session['key'] === $key) {
                return $session;
            }
        }

        return null;
    }

    /** @return list<string> What a form may send. */
    public function keys(): array
    {
        return [...array_column($this->sessions(), 'key'), self::LEGACY];
    }

    /** What the session is called here. */
    public function name(string $key): string
    {
        $own = $this->session($key)['name'] ?? '';

        return $own !== '' ? $own : match ($key) {
            'morning' => (string) __('Morning'),
            'evening' => (string) __('Evening'),
            self::LEGACY => (string) __('Daily'),
            default => ucfirst(str_replace('_', ' ', $key)),
        };
    }

    /**
     * For the lists on a page.
     *
     * @return list<array{key: string, name: string, starts: string|null, ends: string|null, class_ids: list<int>}>
     */
    public function options(): array
    {
        return array_map(fn (array $session): array => [
            'key' => $session['key'], 'name' => $this->name($session['key']),
            'starts' => $session['starts'], 'ends' => $session['ends'], 'class_ids' => $session['class_ids'],
        ], $this->sessions());
    }

    /** @return array<string, string> Key => name of every session there ever was, for lists of old records. */
    public function names(): array
    {
        $keys = [...array_column($this->all()['sessions'], 'key'), self::LEGACY];

        return array_combine($keys, array_map($this->name(...), $keys));
    }

    /**
     * @param  array<int, mixed>  $sessions
     * @return list<DaySession>
     */
    private function normalSessions(array $sessions): array
    {
        $time = fn (mixed $value): ?string => is_string($value) && preg_match('/^\d{2}:\d{2}$/', $value) === 1 ? $value : null;
        $normal = [];
        foreach ($sessions as $session) {
            if (is_array($session) && is_string($session['key'] ?? null) && $session['key'] !== '') {
                $normal[] = [
                    'key' => $session['key'],
                    'name' => (string) ($session['name'] ?? ''),
                    'starts' => $time($session['starts'] ?? null),
                    'ends' => $time($session['ends'] ?? null),
                    'is_active' => (bool) ($session['is_active'] ?? true),
                    'class_ids' => array_values(array_map(intval(...), (array) ($session['class_ids'] ?? []))),
                ];
            }
        }

        return $normal === [] ? self::SESSIONS : $normal;
    }
}

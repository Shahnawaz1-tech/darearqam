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
 * @phpstan-type DaySession array{key: string, name: string, starts: string|null, ends: string|null, remind_at: string|null, is_active: bool, class_ids: list<int>, section_ids: list<int>, section_classes: list<int>}
 * @phpstan-type Rules array{sessions: list<DaySession>, working_days: list<int>, block_off_days: bool, open_before: int, late_after: int, half_day_after: int|null, early_leave: int, half_day_before: int|null, submit_by: int|null, teacher_edit_days: int, office_edit_days: int|null, lock_after_submit: bool, unmarked: string, bulk_absent: bool, teacher_corrections: bool, reason_required: bool, scan_students: bool, scan_staff: bool, scan_after_close: bool, leave_in_percentage: bool, offline_enabled: bool, offline_days: int, offline_device_days: int, remind_teachers: bool, remind_after: int, remind_every: int, remind_times: int, tell_missing: bool, tell_submitted: bool, leave_by_teachers: bool, card_months: int|null}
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
        ['key' => 'morning', 'name' => '', 'starts' => null, 'ends' => null, 'remind_at' => null, 'is_active' => true, 'class_ids' => [], 'section_ids' => [], 'section_classes' => []],
        ['key' => 'evening', 'name' => '', 'starts' => null, 'ends' => null, 'remind_at' => null, 'is_active' => true, 'class_ids' => [], 'section_ids' => [], 'section_classes' => []],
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
        'bulk_absent' => true,
        'teacher_corrections' => true,
        'reason_required' => false,
        'scan_students' => true,
        'scan_staff' => true,
        'scan_after_close' => false,
        'leave_in_percentage' => true,
        'offline_enabled' => true,
        'offline_days' => 7,
        'offline_device_days' => 14,
        // Teachers are asked in the app for a register that is not in. It needs a session with a time.
        'remind_teachers' => true,
        // Minutes after the start of the session, minutes between two reminders, and how many at most.
        'remind_after' => 10,
        'remind_every' => 30,
        'remind_times' => 3,
        // What the office hears about registers.
        'tell_missing' => true,
        'tell_submitted' => true,
        // Whether teachers may answer the leave of their own students.
        'leave_by_teachers' => true,
        // How long a new card works. Null: until it is replaced.
        'card_months' => null,
    ];

    private const NULLABLE = ['half_day_after', 'half_day_before', 'submit_by', 'office_edit_days', 'card_months'];

    public function __construct(private readonly TenantContext $context, private readonly SyllabusSettings $syllabus) {}

    /** @return Rules */
    public function all(): array
    {
        $saved = $this->context->current()->attendance_settings ?? [];
        $rules = [];
        foreach (self::DEFAULTS as $key => $default) {
            $value = array_key_exists($key, $saved) ? $saved[$key] : $default;
            $rules[$key] = match (true) {
                $key === 'unmarked' => in_array($value, self::UNMARKED, true) ? $value : $default,
                is_bool($default) => (bool) $value,
                in_array($key, self::NULLABLE, true) => $value === null ? null : (int) $value,
                default => (int) $value,
            };
        }

        /** @var Rules */
        return [
            'sessions' => $this->normalSessions((array) ($saved['sessions'] ?? self::SESSIONS)),
            // The week of the syllabus until attendance gets its own.
            'working_days' => array_map(intval(...), array_values((array) ($saved['working_days'] ?? $this->syllabus->all()['working_days']))),
            ...$rules,
        ];
    }

    /** @param array<string, mixed> $settings */
    public function save(Tenant $tenant, array $settings): void
    {
        $tenant->forceFill(['attendance_settings' => [...$this->all(), ...$settings]])->save();
    }

    /**
     * The sessions of a normal day, in order. With a class only those it takes
     * part in, and with a section only those of that section.
     *
     * @return list<DaySession>
     */
    public function sessions(?int $classId = null, ?int $sectionId = null): array
    {
        return array_values(array_filter($this->all()['sessions'], fn (array $session): bool => $session['is_active']
            && ($classId === null || self::takesPart($session, $classId, $sectionId))));
    }

    /**
     * Whether a class, or one section of it, has this session. Without a section
     * one that has it is enough; 0 stands for students who are in no section.
     *
     * @param  DaySession  $session
     */
    public static function takesPart(array $session, int $classId, ?int $sectionId = null): bool
    {
        return ($session['class_ids'] === [] && $session['section_ids'] === [])
            || in_array($classId, $session['class_ids'], true)
            || ($sectionId === null ? in_array($classId, $session['section_classes'], true) : in_array($sectionId, $session['section_ids'], true));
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
    public function name(string $key, ?string $locale = null): string
    {
        $own = $this->session($key)['name'] ?? '';

        return $own !== '' ? $own : match ($key) {
            'morning' => (string) __('Morning', [], $locale),
            'evening' => (string) __('Evening', [], $locale),
            self::LEGACY => (string) __('Daily', [], $locale),
            default => ucfirst(str_replace('_', ' ', $key)),
        };
    }

    /**
     * For the lists on a page.
     *
     * @return list<array{key: string, name: string, starts: string|null, ends: string|null, class_ids: list<int>, section_ids: list<int>, section_classes: list<int>}>
     */
    public function options(): array
    {
        return array_map(fn (array $session): array => [
            'key' => $session['key'], 'name' => $this->name($session['key']),
            'starts' => $session['starts'], 'ends' => $session['ends'],
            'class_ids' => $session['class_ids'], 'section_ids' => $session['section_ids'], 'section_classes' => $session['section_classes'],
        ], $this->sessions());
    }

    /** @return array<string, string> Key => name of every session there ever was, for lists of old records. */
    public function names(): array
    {
        $keys = [...array_column($this->all()['sessions'], 'key'), self::LEGACY];

        return array_combine($keys, array_map(fn (string $key): string => $this->name($key), $keys));
    }

    /**
     * @param  array<int, mixed>  $sessions
     * @return list<DaySession>
     */
    private function normalSessions(array $sessions): array
    {
        $time = fn (mixed $value): ?string => is_string($value) && preg_match('/^\d{2}:\d{2}$/', $value) === 1 ? $value : null;
        $ids = fn (mixed $value): array => array_values(array_map(intval(...), (array) $value));
        $normal = [];
        foreach ($sessions as $session) {
            if (is_array($session) && is_string($session['key'] ?? null) && $session['key'] !== '') {
                $normal[] = [
                    'key' => $session['key'],
                    'name' => (string) ($session['name'] ?? ''),
                    'starts' => $time($session['starts'] ?? null),
                    'ends' => $time($session['ends'] ?? null),
                    'remind_at' => $time($session['remind_at'] ?? null),
                    'is_active' => (bool) ($session['is_active'] ?? true),
                    'class_ids' => $ids($session['class_ids'] ?? []),
                    'section_ids' => $ids($session['section_ids'] ?? []),
                    // The classes of those sections, so that nobody has to look them up.
                    'section_classes' => $ids($session['section_classes'] ?? []),
                ];
            }
        }

        return $normal === [] ? self::SESSIONS : $normal;
    }
}

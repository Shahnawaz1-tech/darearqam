<?php

namespace App\Services\Syllabus;

use App\Models\Tenant;
use App\Tenancy\TenantContext;

/** How this madrasa runs its syllabus progress. Read fresh from the open madrasa. */
class SyllabusSettings
{
    public const ALERTS = ['upcoming', 'reminder', 'missed_entry', 'behind', 'target_near', 'completed'];

    public const CHANNELS = ['whatsapp', 'sms'];

    private const DEFAULTS = [
        // 0 is Sunday. Used where the timetable has no periods of the subject. Friday is off.
        'working_days' => [0, 1, 2, 3, 4, 6],
        // Percent points a class may differ from its plan and still be on track.
        'tolerance' => 5,
        // How far back a teacher may record or correct.
        'backdate_days' => 7,
        // How long before the target date an unfinished syllabus is reported.
        'near_days' => 14,
        // The hour of the day, in the madrasa's time, when alerts go out.
        'send_hour' => 17,
        // whatsapp, sms, or nothing beside the notification in the app.
        'channel' => null,
        'operators_view' => false,
    ];

    public function __construct(private readonly TenantContext $context) {}

    /** @return array{working_days: list<int>, tolerance: int, backdate_days: int, near_days: int, send_hour: int, channel: string|null, operators_view: bool, alerts: array<string, bool>} */
    public function all(): array
    {
        $saved = $this->context->current()->syllabus_settings ?? [];
        $days = array_values(array_unique(array_filter(array_map(fn ($day): int => (int) $day, (array) ($saved['working_days'] ?? self::DEFAULTS['working_days'])), fn (int $day): bool => $day >= 0 && $day <= 6)));

        return [
            'working_days' => $days === [] ? self::DEFAULTS['working_days'] : $days,
            'tolerance' => (int) ($saved['tolerance'] ?? self::DEFAULTS['tolerance']),
            'backdate_days' => (int) ($saved['backdate_days'] ?? self::DEFAULTS['backdate_days']),
            'near_days' => (int) ($saved['near_days'] ?? self::DEFAULTS['near_days']),
            'send_hour' => (int) ($saved['send_hour'] ?? self::DEFAULTS['send_hour']),
            'channel' => in_array($saved['channel'] ?? null, self::CHANNELS, true) ? $saved['channel'] : null,
            'operators_view' => (bool) ($saved['operators_view'] ?? self::DEFAULTS['operators_view']),
            'alerts' => array_combine(self::ALERTS, array_map(fn (string $type): bool => (bool) ($saved['alerts'][$type] ?? true), self::ALERTS)),
        ];
    }

    /** @param array<string, mixed> $settings */
    public function save(Tenant $tenant, array $settings): void
    {
        $tenant->forceFill(['syllabus_settings' => [...$this->all(), ...$settings]])->save();
    }
}

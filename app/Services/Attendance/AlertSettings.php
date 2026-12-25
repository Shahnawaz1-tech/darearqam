<?php

namespace App\Services\Attendance;

use App\Tenancy\TenantContext;

/**
 * What parents and the office are told about attendance, and from which numbers
 * on somebody appears in a list. There is no limit for a low percentage until
 * the madrasa enters one.
 *
 * @phpstan-type Alerts array{enabled: bool, late_threshold: int, absent_threshold: int, lookback_days: int, consecutive_threshold: int, low_percent: int|null, low_min_sessions: int, tell_absent: bool, tell_late: bool, tell_early: bool, tell_repeated: bool, tell_consecutive: bool, tell_low: bool, app_enabled: bool, email_enabled: bool, whatsapp_enabled: bool, sms_enabled: bool}
 */
class AlertSettings
{
    public const CHANNELS = ['app', 'email', 'whatsapp', 'sms'];

    /** Kind of alert => the switch that turns it on. */
    public const TYPES = [
        'absent_today' => 'tell_absent',
        'late_today' => 'tell_late',
        'left_early' => 'tell_early',
        'absent' => 'tell_repeated',
        'late' => 'tell_repeated',
        'consecutive' => 'tell_consecutive',
        'low' => 'tell_low',
    ];

    private const DEFAULTS = [
        'enabled' => false,
        'late_threshold' => 3,
        'absent_threshold' => 2,
        'lookback_days' => 30,
        'consecutive_threshold' => 3,
        'low_percent' => null,
        // Below this many marked sessions a percentage says little.
        'low_min_sessions' => 10,
        'tell_absent' => false,
        'tell_late' => false,
        'tell_early' => false,
        'tell_repeated' => true,
        'tell_consecutive' => false,
        'tell_low' => false,
        'app_enabled' => false,
        'email_enabled' => false,
        'whatsapp_enabled' => true,
        'sms_enabled' => false,
    ];

    public function __construct(private readonly TenantContext $context) {}

    /** @return Alerts */
    public function all(): array
    {
        $saved = $this->context->current()->attendance_alert_settings ?? [];
        $settings = [];
        foreach (self::DEFAULTS as $key => $default) {
            $value = array_key_exists($key, $saved) ? $saved[$key] : $default;
            $settings[$key] = match (true) {
                is_bool($default) => (bool) $value,
                $value === null => null,
                default => (int) $value,
            };
        }

        /** @var Alerts $settings */
        return $settings;
    }

    /** Whether the server has what a channel needs. */
    public static function ready(string $channel): bool
    {
        return match ($channel) {
            'app' => true,
            'email' => ! in_array(config('mail.default'), ['log', null], true),
            'whatsapp' => filled(config('services.whatsapp_cloud.phone_number_id')) && filled(config('services.whatsapp_cloud.access_token'))
                && filled(config('services.whatsapp_cloud.template')),
            'sms' => filled(config('services.twilio.account_sid')) && filled(config('services.twilio.auth_token')) && filled(config('services.twilio.sms_from')),
            default => false,
        };
    }
}

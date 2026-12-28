<?php

namespace App\Services\Attendance;

use App\Services\WhatsAppAccount;
use App\Tenancy\TenantContext;

/**
 * What parents and the office are told about attendance, and from which numbers
 * on somebody appears in a list. There is no limit for a low percentage until
 * the madrasa enters one.
 *
 * @phpstan-type Alerts array{enabled: bool, late_threshold: int, absent_threshold: int, lookback_days: int, consecutive_threshold: int, low_percent: int|null, low_min_sessions: int, tell_absent: bool, tell_late: bool, tell_leave: bool, tell_early: bool, tell_repeated: bool, tell_consecutive: bool, tell_low: bool, tell_leave_asked: bool, tell_leave_answer: bool, app_enabled: bool, email_enabled: bool, whatsapp_enabled: bool, sms_enabled: bool, report_weekly: bool, report_monthly: bool}
 */
class AlertSettings
{
    public const CHANNELS = ['app', 'email', 'whatsapp', 'sms'];

    /** Kind of alert => the switch that turns it on. */
    public const TYPES = [
        'absent_today' => 'tell_absent',
        'late_today' => 'tell_late',
        'leave_today' => 'tell_leave',
        'left_early' => 'tell_early',
        'absent' => 'tell_repeated',
        'late' => 'tell_repeated',
        'consecutive' => 'tell_consecutive',
        'low' => 'tell_low',
        'leave_asked' => 'tell_leave_asked',
        'leave_approved' => 'tell_leave_answer',
        'leave_refused' => 'tell_leave_answer',
    ];

    /** Reports that go out by themselves once a week or month is over. */
    public const REPORTS = ['report_weekly', 'report_monthly'];

    /** Until a madrasa saves its own choice, parents hear in the app only. Nothing leaves by email, WhatsApp or SMS. */
    private const DEFAULTS = [
        'enabled' => true,
        'late_threshold' => 3,
        'absent_threshold' => 2,
        'lookback_days' => 30,
        'consecutive_threshold' => 3,
        'low_percent' => null,
        // Below this many marked sessions a percentage says little.
        'low_min_sessions' => 10,
        'tell_absent' => true,
        'tell_late' => true,
        'tell_leave' => true,
        'tell_early' => false,
        'tell_repeated' => true,
        'tell_consecutive' => false,
        'tell_low' => false,
        'tell_leave_asked' => true,
        'tell_leave_answer' => true,
        'app_enabled' => true,
        'email_enabled' => false,
        'whatsapp_enabled' => false,
        'sms_enabled' => false,
        'report_weekly' => false,
        'report_monthly' => false,
    ];

    public function __construct(private readonly TenantContext $context) {}

    /** @return Alerts */
    public function all(): array
    {
        $saved = $this->context->current()->attendance_alert_settings ?? [];
        // Saved before leave had a switch of its own: it follows the one for absence.
        if (isset($saved['tell_absent'])) {
            $saved += ['tell_leave' => $saved['tell_absent']];
        }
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

    /** @return list<string> The channels the madrasa switched on. */
    public function channels(): array
    {
        $settings = $this->all();

        return array_values(array_filter(self::CHANNELS, fn (string $channel): bool => $settings[$channel.'_enabled']));
    }

    /** Whether the server, or for WhatsApp the madrasa itself, has what a channel needs. */
    public static function ready(string $channel): bool
    {
        return match ($channel) {
            'app' => true,
            'email' => ! in_array(config('mail.default'), ['log', null], true),
            'whatsapp' => app(WhatsAppAccount::class)->ready('alert'),
            'sms' => filled(config('services.twilio.account_sid')) && filled(config('services.twilio.auth_token')) && filled(config('services.twilio.sms_from')),
            default => false,
        };
    }
}

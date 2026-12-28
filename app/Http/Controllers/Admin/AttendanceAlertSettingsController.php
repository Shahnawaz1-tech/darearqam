<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Http\Controllers\Controller;
use App\Jobs\DeliverAttendanceAlert;
use App\Models\AttendanceAlertLog;
use App\Models\Tenant;
use App\Services\Attendance\AlertSettings;
use App\Services\Attendance\AttendanceSettings;
use App\Services\WhatsAppAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Whom the madrasa tells about attendance, and what became of the messages. */
class AttendanceAlertSettingsController extends Controller
{
    use ActsInMadrasa;

    private const RETRYABLE = ['failed', 'partial', 'skipped'];

    public function edit(Request $request, AlertSettings $alerts, AttendanceSettings $attendance, WhatsAppAccount $whatsApp): Response
    {
        Gate::authorize('update', Tenant::class);
        $status = $this->text($request, 'status', 10);
        $status = in_array($status, ['pending', 'sent', ...self::RETRYABLE], true) ? $status : '';
        $names = $attendance->names();

        return Inertia::render('admin/settings/attendance-alerts', [
            'settings' => $alerts->all(),
            'providers' => [
                ...array_combine(AlertSettings::CHANNELS, array_map(AlertSettings::ready(...), AlertSettings::CHANNELS)),
                'whatsapp_own' => $whatsApp->isOwn(),
                'whatsapp_template' => $whatsApp->template('alert')['name'],
                'whatsapp_report_template' => $whatsApp->template('report')['name'],
                'whatsapp_notice_template' => $whatsApp->template('notice')['name'],
                'whatsapp_language' => $whatsApp->template('alert')['language'],
            ],
            'deliveries' => AttendanceAlertLog::query()->with('student:id,name,tenant_id')
                ->when($status !== '', fn ($query) => $query->where('status', $status))
                ->orderByDesc('id')->paginate(20)->withQueryString()
                ->through(fn (AttendanceAlertLog $log): array => [
                    'id' => $log->id, 'student' => $log->student?->name, 'type' => $log->alert_type,
                    'date' => $log->alert_date->toDateString(), 'session' => $names[$log->session] ?? $log->session,
                    'occurrences' => $log->occurrences, 'status' => $log->status, 'attempts' => $log->attempts,
                    'reason' => is_string($log->delivery_results['reason'] ?? null) ? $log->delivery_results['reason'] : null,
                    'channels' => array_map(fn (string $channel, array $result): array => [
                        'channel' => $channel, 'ok' => (bool) ($result['ok'] ?? false), 'detail' => (string) ($result['detail'] ?? ''),
                    ], array_keys($results = array_filter($log->delivery_results ?? [], is_array(...))), $results),
                    'whatsapp_status' => $log->whatsapp_status,
                    'whatsapp_at' => $log->whatsapp_at?->toIso8601String(),
                    'created_at' => $log->created_at?->toIso8601String(),
                    'can_retry' => in_array($log->status, self::RETRYABLE, true),
                ]),
            'filters' => ['status' => $status],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        Gate::authorize('update', Tenant::class);
        $switches = array_fill_keys([
            'enabled', ...AlertSettings::REPORTS, ...array_unique(array_values(AlertSettings::TYPES)), ...array_map(fn (string $channel): string => $channel.'_enabled', AlertSettings::CHANNELS),
        ], ['required', 'boolean']);
        $settings = $request->validate([
            ...$switches,
            // A page that was open before these came does not send them.
            'tell_leave_asked' => ['sometimes', 'boolean'],
            'tell_leave_answer' => ['sometimes', 'boolean'],
            'late_threshold' => ['required', 'integer', 'between:2,20'],
            'absent_threshold' => ['required', 'integer', 'between:2,20'],
            'lookback_days' => ['required', 'integer', 'between:1,90'],
            'consecutive_threshold' => ['required', 'integer', 'between:2,30'],
            'low_percent' => ['nullable', 'integer', 'between:1,99', 'required_if:tell_low,true'],
            'low_min_sessions' => ['required', 'integer', 'between:1,100'],
        ]);
        $chosen = array_values(array_filter(AlertSettings::CHANNELS, fn (string $channel): bool => (bool) $settings[$channel.'_enabled']));

        $sends = $settings['enabled'] || $settings['report_weekly'] || $settings['report_monthly'];
        if ($sends && $chosen === []) {
            throw ValidationException::withMessages(['channels' => __('Select at least one parent messaging channel.')]);
        }
        foreach ($sends ? $chosen : [] as $channel) {
            if (! AlertSettings::ready($channel)) {
                throw ValidationException::withMessages([$channel.'_enabled' => match ($channel) {
                    'whatsapp' => __('Connect WhatsApp in the WhatsApp settings before you switch this on.'),
                    'sms' => __('Configure Twilio SMS credentials in the server environment before enabling these alerts.'),
                    default => __('This channel is not set up on the server, so it cannot be switched on.'),
                }]);
            }
        }

        $this->tenant()->update(['attendance_alert_settings' => [...$this->tenant()->attendance_alert_settings ?? [], ...$settings]]);

        return back()->with('success', __('Attendance alert settings saved.'));
    }

    /** Only the channels that did not accept the message are tried again. */
    public function retry(AttendanceAlertLog $alert): RedirectResponse
    {
        Gate::authorize('update', Tenant::class);
        $waiting = AttendanceAlertLog::query()->whereKey($alert->id)->whereIn('status', self::RETRYABLE)->update(['status' => 'pending']);
        $this->refuseIf($waiting === 0, __('This alert is already on its way or was sent.'));
        DeliverAttendanceAlert::dispatch($this->tenant()->id, $alert->id);

        return back()->with('success', __('The message will be tried again.'));
    }
}

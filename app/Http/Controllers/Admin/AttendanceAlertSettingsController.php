<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AttendanceAlertSettingsController extends Controller
{
    private const DEFAULTS = [
        'enabled' => false,
        'late_threshold' => 3,
        'absent_threshold' => 2,
        'lookback_days' => 30,
        'whatsapp_enabled' => true,
        'sms_enabled' => false,
    ];

    public function edit(TenantContext $tenantContext): Response
    {
        Gate::authorize('update', Tenant::class);
        $tenant = $tenantContext->current();
        abort_unless($tenant instanceof Tenant, 403);

        return Inertia::render('admin/settings/attendance-alerts', [
            'settings' => array_merge(self::DEFAULTS, $tenant->attendance_alert_settings ?? []),
            'providers' => [
                'whatsapp' => filled(config('services.whatsapp_cloud.phone_number_id')) && filled(config('services.whatsapp_cloud.access_token')),
                'sms' => filled(config('services.twilio.account_sid')) && filled(config('services.twilio.auth_token')) && filled(config('services.twilio.sms_from')),
                'whatsapp_template' => config('services.whatsapp_cloud.template'),
                'whatsapp_language' => config('services.whatsapp_cloud.language'),
            ],
            'recentDeliveries' => DB::table('attendance_alert_logs as logs')
                ->join('students', 'students.id', '=', 'logs.student_id')
                ->where('logs.tenant_id', $tenant->id)
                ->orderByDesc('logs.created_at')
                ->limit(20)
                ->get(['logs.id', 'students.name as student', 'logs.alert_type', 'logs.alert_date', 'logs.session', 'logs.occurrences', 'logs.status', 'logs.delivery_results', 'logs.created_at'])
                ->map(fn ($row): array => [
                    'id' => (int) $row->id,
                    'student' => $row->student,
                    'type' => $row->alert_type,
                    'date' => $row->alert_date,
                    'session' => $row->session,
                    'occurrences' => (int) $row->occurrences,
                    'status' => $row->status,
                    'channels' => is_string($row->delivery_results) ? array_keys(json_decode($row->delivery_results, true) ?? []) : [],
                    'created_at' => $row->created_at,
                ])->all(),
        ]);
    }

    public function update(Request $request, TenantContext $tenantContext): RedirectResponse
    {
        Gate::authorize('update', Tenant::class);
        $tenant = $tenantContext->current();
        abort_unless($tenant instanceof Tenant, 403);

        $settings = $request->validate([
            'enabled' => ['required', 'boolean'],
            'late_threshold' => ['required', 'integer', 'between:2,20'],
            'absent_threshold' => ['required', 'integer', 'between:2,20'],
            'lookback_days' => ['required', 'integer', 'between:1,90'],
            'whatsapp_enabled' => ['required', 'boolean'],
            'sms_enabled' => ['required', 'boolean'],
        ]);

        if (! $settings['whatsapp_enabled'] && ! $settings['sms_enabled']) {
            return back()->withErrors(['channels' => __('Select at least one parent messaging channel.')]);
        }

        if ($settings['enabled'] && $settings['whatsapp_enabled'] && (! filled(config('services.whatsapp_cloud.phone_number_id')) || ! filled(config('services.whatsapp_cloud.access_token')))) {
            return back()->withErrors(['whatsapp_enabled' => __('Configure WhatsApp Cloud API credentials in the server environment before enabling these alerts.')]);
        }

        if ($settings['enabled'] && $settings['sms_enabled'] && (! filled(config('services.twilio.account_sid')) || ! filled(config('services.twilio.auth_token')) || ! filled(config('services.twilio.sms_from')))) {
            return back()->withErrors(['sms_enabled' => __('Configure Twilio SMS credentials in the server environment before enabling these alerts.')]);
        }

        $tenant->update(['attendance_alert_settings' => $settings]);

        return back()->with('success', __('Attendance alert settings saved.'));
    }
}

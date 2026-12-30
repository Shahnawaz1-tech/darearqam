<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Http\Controllers\Controller;
use App\Models\AttendanceAlertLog;
use App\Models\Tenant;
use App\Models\WhatsAppTestMessage;
use App\Services\Attendance\AlertSettings;
use App\Services\WhatsAppAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The WhatsApp Business account of the madrasa. Its secrets go in here and never come back out. */
class WhatsAppSettingsController extends Controller
{
    use ActsInMadrasa;

    public function edit(WhatsAppAccount $account, AlertSettings $alerts): Response
    {
        Gate::authorize('update', Tenant::class);
        $saved = $account->saved();
        $since = now()->subDays(30);
        $sent = AttendanceAlertLog::query()->where('created_at', '>=', $since)->whereNotNull('whatsapp_id')->toBase()
            ->groupBy('whatsapp_status')->selectRaw('whatsapp_status, COUNT(*) as total')->pluck('total', 'whatsapp_status');

        return Inertia::render('admin/settings/whatsapp', [
            'settings' => [
                ...array_diff_key($saved, array_flip(['access_token', 'app_secret', 'verify_token', 'checked'])),
                'has_token' => $saved['access_token'] !== '', 'has_secret' => $saved['app_secret'] !== '',
            ],
            'status' => [
                // Whose number messages go out with now.
                'account' => $account->credentials() === null ? 'none' : ($account->isOwn() ? 'own' : 'server'),
                'ready' => ['alert' => $account->ready('alert'), 'notice' => $account->ready('notice'), 'report' => $account->ready('report')],
                'checked' => $saved['checked'],
                'alerts_on' => $alerts->all()['whatsapp_enabled'],
            ],
            'callback' => $saved['verify_token'] === '' ? null : [
                'url' => route('webhooks.whatsapp', ['madrasa' => $this->tenant()->id]), 'verify_token' => $saved['verify_token'],
                'works' => str_starts_with(route('webhooks.whatsapp', ['madrasa' => $this->tenant()->id]), 'https://') && $saved['app_secret'] !== '',
            ],
            'sent' => ['total' => (int) $sent->sum(), 'delivered' => (int) ($sent['delivered'] ?? 0) + (int) ($sent['read'] ?? 0), 'read' => (int) ($sent['read'] ?? 0), 'failed' => (int) ($sent['failed'] ?? 0)],
            'testRequestId' => (string) Str::uuid(),
            'testMessages' => WhatsAppTestMessage::query()->latest('id')->limit(20)->get([
                'id', 'recipient', 'template', 'body', 'status', 'provider_reference', 'detail', 'created_at',
            ]),
        ]);
    }

    public function update(Request $request, WhatsAppAccount $account): RedirectResponse
    {
        Gate::authorize('update', Tenant::class);
        $template = ['nullable', 'string', 'max:512', 'regex:/^[a-z0-9_]+$/D'];
        $language = ['required', 'string', 'regex:/^[a-z]{2,3}(_[A-Za-z]{2,4})?$/D'];
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'phone_number_id' => ['nullable', 'required_if:enabled,true', 'string', 'regex:/^\d{5,30}$/D'],
            'access_token' => ['nullable', 'string', 'max:1000', 'regex:/^\S+$/D'],
            'app_secret' => ['nullable', 'string', 'max:200', 'regex:/^\S+$/D'],
            'alert_template' => [...$template, 'required_if:enabled,true'], 'alert_language' => $language,
            'notice_template' => $template, 'notice_language' => $language,
            'report_template' => $template, 'report_language' => $language,
            'report_document' => ['required', 'boolean'],
        ]);
        if ($data['enabled'] && blank($data['access_token'] ?? null) && $account->saved()['access_token'] === '') {
            throw ValidationException::withMessages(['access_token' => __('Enter the access token of your WhatsApp Business account.')]);
        }
        $account->save($this->tenant(), array_map(fn (mixed $value): mixed => $value ?? '', $data));

        return back()->with('success', __('WhatsApp settings saved.'));
    }

    /** Asks Meta about the number. Nobody gets a message. */
    public function check(WhatsAppAccount $account): RedirectResponse
    {
        Gate::authorize('update', Tenant::class);
        $this->refuseIf($account->credentials() === null, __('Save the number and the access token first.'));
        $result = $account->check($this->tenant());

        return $result['ok']
            ? back()->with('success', __('Connected: :name :number', ['name' => (string) $result['name'], 'number' => (string) $result['number']]))
            : back()->withErrors(['check' => $result['detail'] === 'not_reached' ? __('WhatsApp could not be reached. Try again later.') : __('WhatsApp did not accept the number and the token (:detail).', ['detail' => $result['detail']])]);
    }

    /** Takes the account of the madrasa away, with its secrets. */
    public function destroy(WhatsAppAccount $account): RedirectResponse
    {
        Gate::authorize('update', Tenant::class);
        $account->forget($this->tenant());

        return back()->with('success', __('The WhatsApp account was removed.'));
    }
}

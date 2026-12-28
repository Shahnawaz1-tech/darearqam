<?php

use App\Models\AttendanceAlertLog;
use App\Models\Branch;
use App\Models\StudentGuardian;
use App\Models\Tenant;
use App\Services\Attendance\ParentReports;
use App\Services\AttendanceAlertMessenger;
use App\Services\WhatsAppAccount;
use App\Services\WhatsAppNews;
use App\Tenancy\TenantContext;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Http::preventStrayRequests();
    config(['services.whatsapp_cloud' => ['phone_number_id' => '', 'access_token' => '', 'api_version' => 'v1', 'verify_token' => '', 'app_secret' => '']]);
    $this->madrasa = attendanceMadrasa();
    ['tenant' => $this->tenant, 'owner' => $this->owner, 'teacher' => $this->teacher] = $this->madrasa;
    $this->ahmad = $this->madrasa['students'][0];
    $this->parent = member($this->tenant, Tenant::ROLE_PARENT);
    owned($this->tenant, StudentGuardian::class, ['student_id' => $this->ahmad->id, 'user_id' => $this->parent->id, 'name' => 'Father', 'relationship' => 'father', 'phone' => '03001234567', 'can_receive_attendance_alerts' => true, 'is_primary' => true]);
    $this->form = ['enabled' => true, 'phone_number_id' => '109876543210', 'access_token' => 'EAAG-made-up-token', 'app_secret' => 'made-up-secret', 'alert_template' => 'attendance_alert', 'alert_language' => 'en',
        'notice_template' => 'madrasa_notice', 'notice_language' => 'en', 'report_template' => 'attendance_report', 'report_language' => 'en', 'report_document' => true];
    $this->own = fn (array $more = []) => openAs($this->owner, $this->tenant)->put('/admin/settings/whatsapp', [...$this->form, ...$more]);
    $this->alerts = fn (array $settings = []) => $this->tenant->fresh()->forceFill(['attendance_alert_settings' => ['enabled' => true, 'whatsapp_enabled' => true, ...$settings]])->save();
    $this->mark = fn (string $status) => openAs($this->owner, $this->tenant)->post('/admin/attendance', marks([[$this->ahmad, $status]]))->assertSessionHasNoErrors();
    $this->log = fn () => AttendanceAlertLog::withoutGlobalScopes()->latest('id')->first();
    $this->status = fn (AttendanceAlertLog $log, string $status, array $more = []): string => (string) json_encode(['entry' => [['changes' => [['value' => ['statuses' => [
        ['id' => $log->whatsapp_id, 'status' => $status, 'biz_opaque_callback_data' => WhatsAppNews::about((int) $log->tenant_id, (int) $log->id), ...$more],
    ]]]]]]]);
    $this->call_ = fn (string $body, ?int $madrasa = null, string $secret = 'made-up-secret') => $this->call('POST', '/api/webhooks/whatsapp'.($madrasa === null ? '' : "/{$madrasa}"),
        server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, $secret)], content: $body);
});

test('the account is saved encrypted and its secrets never reach a page', function () {
    ($this->own)()->assertSessionHasNoErrors()->assertSessionHas('success');
    $raw = DB::table('tenants')->where('id', $this->tenant->id)->value('whatsapp_settings');
    expect($raw)->not->toContain('made-up')->and($this->tenant->fresh()->toArray())->not->toHaveKey('whatsapp_settings');

    $page = $this->get('/admin/settings/whatsapp')->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/settings/whatsapp')
        ->where('settings.has_token', true)->where('settings.has_secret', true)->where('settings.phone_number_id', '109876543210')->missing('settings.access_token')->missing('settings.app_secret')
        ->where('status.account', 'own')->where('status.ready', ['alert' => true, 'notice' => true, 'report' => true])
        ->where('callback.url', fn (string $url): bool => str_ends_with($url, "/api/webhooks/whatsapp/{$this->tenant->id}")));
    expect($page->getContent())->not->toContain('made-up');

    // Leaving the fields empty keeps what is there.
    ($this->own)(['access_token' => '', 'app_secret' => null])->assertSessionHasNoErrors();
    app(TenantContext::class)->initialize($this->owner->tenants()->get(), $this->tenant->fresh());
    expect(app(WhatsAppAccount::class)->saved())->access_token->toBe('EAAG-made-up-token')->app_secret->toBe('made-up-secret');
    $this->delete('/admin/settings/whatsapp')->assertSessionHasNoErrors();
    expect($this->tenant->fresh()->whatsapp_settings)->toBeNull();
});

test('only the head of the madrasa opens the WhatsApp settings', function (string $role) {
    $branch = $role === Tenant::ROLE_BRANCH_ADMIN ? Branch::factory()->create(['tenant_id' => $this->tenant->id]) : null;
    openAs(member($this->tenant, $role, $branch), $this->tenant)->get('/admin/settings/whatsapp')->assertForbidden();
    $this->put('/admin/settings/whatsapp', $this->form)->assertForbidden();
    $this->post('/admin/settings/whatsapp/check')->assertForbidden();
    $this->delete('/admin/settings/whatsapp')->assertForbidden();
    expect($this->tenant->fresh()->whatsapp_settings)->toBeNull();
})->with([Tenant::ROLE_BRANCH_ADMIN, Tenant::ROLE_STAFF, Tenant::ROLE_ACCOUNTANT, Tenant::ROLE_PARENT, Tenant::ROLE_STUDENT]);

test('wrong entries are refused', function (string $field, mixed $value) {
    ($this->own)([$field => $value])->assertSessionHasErrors($field);
    expect($this->tenant->fresh()->whatsapp_settings)->toBeNull();
})->with([['phone_number_id', '+92 300 1234567'], ['phone_number_id', ''], ['access_token', ''], ['access_token', 'two words'], ['alert_template', 'Not A Name'], ['alert_template', ''], ['alert_language', 'english!']]);

test('the check asks Meta about the number and remembers the answer', function () {
    ($this->own)();
    Http::fake(['graph.facebook.com/v1/109876543210?*' => Http::sequence()->push(['display_phone_number' => '+92 300 0000000', 'verified_name' => 'Attendance Madrasa'])->push([], 401)]);
    $this->post('/admin/settings/whatsapp/check')->assertSessionHasNoErrors()->assertSessionHas('success');
    expect($this->tenant->fresh()->whatsapp_settings['checked'])->ok->toBeTrue()->number->toBe('+92 300 0000000');
    $this->post('/admin/settings/whatsapp/check')->assertSessionHasErrors('check');
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'messages'));
});

test('an absence goes out with the number and the template of the madrasa', function () {
    ($this->own)();
    ($this->alerts)();
    Http::fake(['graph.facebook.com/v1/109876543210/messages' => Http::response(['messages' => [['id' => 'wamid.1']]])]);
    ($this->mark)('absent');
    $log = ($this->log)();
    expect($log)->status->toBe('sent')->whatsapp_id->toBe('wamid.1')->whatsapp_status->toBe('sent');
    Http::assertSent(fn (Request $request): bool => $request['template']['name'] === 'attendance_alert' && $request['biz_opaque_callback_data'] === "attendance:{$this->tenant->id}:{$log->id}"
        && array_column($request['template']['components'][0]['parameters'], 'text') === ['Ahmad', 'Ula', '—', 'Absent', '10 March 2026', 'Morning', 'Attendance Madrasa']);
    // Saving again does not send again.
    ($this->mark)('present');
    ($this->mark)('absent');
    Http::assertSentCount(1);
});

test('without any account the message stays in the app and the page says so', function () {
    ($this->alerts)();
    ($this->mark)('absent');
    expect(($this->log)())->status->toBe('partial')->and(($this->log)()->delivery_results['whatsapp']['detail'])->toBe('not_set_up')
        ->and(DB::table('notifications')->where('notifiable_id', $this->parent->id)->count())->toBe(1)
        ->and(DB::table('notifications')->where('notifiable_id', $this->owner->id)->where('data', 'like', '%whatsapp%')->count())->toBe(1);
    openAs($this->owner, $this->tenant)->get('/admin/settings/whatsapp')->assertInertia(fn (Assert $page) => $page->where('status.account', 'none')->where('callback', null));
});

test('a report goes out as a file where the template has room for one', function () {
    ($this->own)();
    ($this->alerts)();
    attended($this->ahmad, '2026-03-09', 'present');
    Http::fake(['*/media' => Http::response(['id' => 'media-1']), '*/messages' => Http::response(['messages' => [['id' => 'wamid.2']]])]);
    $this->post('/admin/attendance/parent-reports/send?kind=week', ['student' => $this->ahmad->id])->assertSessionHasNoErrors();
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/media') && str_contains($request->body(), '%PDF-'));
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/messages') && $request['template']['name'] === 'attendance_report'
        && $request['template']['components'][0]['parameters'][0]['document']['id'] === 'media-1' && str_ends_with($request['template']['components'][0]['parameters'][0]['document']['filename'], '.pdf'));
});

test('Meta can check the address, with the right word only', function () {
    ($this->own)();
    $word = $this->tenant->fresh()->whatsapp_settings['verify_token'];
    $ask = fn (string $token, ?int $id = null): string => '/api/webhooks/whatsapp/'.($id ?? $this->tenant->id).'?'.http_build_query(['hub.mode' => 'subscribe', 'hub.verify_token' => $token, 'hub.challenge' => '12345']);
    $this->get($ask($word))->assertOk()->assertContent('12345');
    $this->get($ask('wrong'))->assertForbidden();
    $this->get($ask(''))->assertForbidden();
    $this->get($ask($word, 99999))->assertNotFound();
    $this->get('/api/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=&hub.challenge=1')->assertForbidden();
});

test('news about a message moves forward only, and must be signed', function () {
    ($this->own)();
    ($this->alerts)();
    Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.3']]])]);
    ($this->mark)('absent');
    $log = ($this->log)();
    ($this->call_)(($this->status)($log, 'read'), $this->tenant->id, 'another secret')->assertForbidden();
    expect($log->fresh()->whatsapp_status)->toBe('sent');
    ($this->call_)(($this->status)($log, 'read'), $this->tenant->id)->assertOk();
    ($this->call_)(($this->status)($log, 'delivered'), $this->tenant->id)->assertOk();
    ($this->call_)(($this->status)($log, 'failed'), $this->tenant->id)->assertOk();
    expect($log->fresh())->whatsapp_status->toBe('read')->status->toBe('sent');
    foreach (['', '[]', '{"entry":5}', '{"entry":[{"changes":[{"value":{"statuses":[{"id":[]}]}}]}]}'] as $body) {
        ($this->call_)($body, $this->tenant->id)->assertOk();
    }
});

test('a message that was not delivered is told to the office and can be sent again', function () {
    ($this->own)();
    ($this->alerts)();
    Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.4']]])]);
    ($this->mark)('absent');
    $log = ($this->log)();
    ($this->call_)(($this->status)($log, 'failed', ['errors' => [['code' => 131026, 'title' => 'Undeliverable']]]), $this->tenant->id)->assertOk();
    expect($log->fresh())->status->toBe('partial')->whatsapp_status->toBe('failed')->and($log->fresh()->delivery_results['whatsapp'])->ok->toBeFalse()->detail->toBe('not_delivered (code 131026)')
        ->and(DB::table('notifications')->where('notifiable_id', $this->owner->id)->where('data', 'like', '%whatsapp%')->count())->toBe(1);
    openAs($this->owner, $this->tenant)->post("/admin/settings/attendance-alerts/{$log->id}/retry")->assertSessionHasNoErrors();
    Http::assertSentCount(2);
});

test('the account of one madrasa cannot speak for another', function () {
    ($this->own)();
    ($this->alerts)();
    Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.5']]])]);
    ($this->mark)('absent');
    $log = ($this->log)();
    $other = attendanceMadrasa('Other Madrasa');
    openAs($other['owner'], $other['tenant'])->put('/admin/settings/whatsapp', [...$this->form, 'app_secret' => 'other-secret'])->assertSessionHasNoErrors();
    ($this->call_)(($this->status)($log, 'delivered'), $other['tenant']->id, 'other-secret')->assertOk();
    config(['services.whatsapp_cloud.app_secret' => 'server-secret']);
    ($this->call_)(($this->status)($log, 'delivered'), null, 'server-secret')->assertOk();
    expect($log->fresh()->whatsapp_status)->toBe('sent');
    // And its settings page shows only the own account.
    $this->get('/admin/settings/whatsapp')->assertInertia(fn (Assert $page) => $page->where('sent.total', 0));
});

test('texts lose line breaks, which WhatsApp does not take', function () {
    ($this->own)();
    app(TenantContext::class)->initialize($this->owner->tenants()->get(), $this->tenant->fresh());
    Http::fake(['*' => Http::response(['messages' => [['id' => 'x']]])]);
    app(AttendanceAlertMessenger::class)->sendWhatsApp('+923001234567', ["One\n\nTwo", ' ']);
    Http::assertSent(fn (Request $request): bool => array_column($request['template']['components'][0]['parameters'], 'text') === ['One Two', '—']);
    expect(ParentReports::fileName($this->ahmad, app(ParentReports::class)->period('week', '2026-03-10')))->toEndWith('.pdf')->not->toEndWith('.pdf.pdf');
});

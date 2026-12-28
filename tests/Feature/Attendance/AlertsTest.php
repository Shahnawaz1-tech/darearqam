<?php

use App\Models\AttendanceAlertLog;
use App\Models\StaffAttendance;
use App\Models\StudentGuardian;
use App\Models\Tenant;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Http::preventStrayRequests();
    config(['services.whatsapp_cloud' => ['phone_number_id' => '1', 'access_token' => 'test', 'template' => 'attendance', 'language' => 'en', 'api_version' => 'v1'], 'services.twilio' => ['account_sid' => null, 'auth_token' => null, 'sms_from' => null]]);
    $this->madrasa = attendanceMadrasa();
    [$this->ahmad, $this->bilal] = $this->madrasa['students'];
    $this->parent = member($this->madrasa['tenant'], Tenant::ROLE_PARENT);
    $this->guardian = owned($this->madrasa['tenant'], StudentGuardian::class, ['student_id' => $this->ahmad->id, 'user_id' => $this->parent->id, 'name' => 'Father', 'relationship' => 'father', 'phone' => '03001234567', 'can_receive_attendance_alerts' => true, 'is_primary' => true]);
    $this->rules = fn (array $settings) => $this->madrasa['tenant']->forceFill(['attendance_alert_settings' => ['enabled' => true, 'tell_absent' => true, 'whatsapp_enabled' => false, 'app_enabled' => true, ...$settings]])->save();
    $this->mark = fn (string $status, array $more = []) => openAs($this->madrasa['owner'], $this->madrasa['tenant'])->post('/admin/attendance', marks([[$this->ahmad, $status]], $more))->assertSessionHasNoErrors();
    $this->logs = fn () => AttendanceAlertLog::withoutGlobalScopes()->orderBy('id')->get();
});

test('parents are told in the app from the start, and nothing leaves the app until the madrasa chooses that', function () {
    Http::fake();
    Mail::fake();
    ($this->mark)('absent');
    expect(($this->logs)()->sole())->alert_type->toBe('absent_today')->status->toBe('sent')
        ->and(array_keys(($this->logs)()->sole()->delivery_results))->toBe(['app'])
        ->and(DB::table('notifications')->where('notifiable_id', $this->parent->id)->count())->toBe(1);
    Http::assertNothingSent();
    Mail::assertNothingOutgoing();
});

test('a madrasa that switched messages off sends none', function () {
    ($this->rules)(['enabled' => false]);
    ($this->mark)('absent');
    expect(($this->logs)())->toHaveCount(0)->and(DB::table('notifications')->count())->toBe(0);
});

test('leave is told once a day, however many sessions the day has, and only for today', function () {
    ($this->mark)('leave');
    ($this->mark)('leave', ['session' => 'evening']);
    ($this->mark)('leave', ['date' => '2026-03-09']);
    expect(($this->logs)()->sole())->alert_type->toBe('leave_today')->status->toBe('sent')
        ->and(DB::table('notifications')->where('notifiable_id', $this->parent->id)->count())->toBe(1);
    openAs($this->parent, $this->madrasa['tenant'])->get('/parent/dashboard')->assertInertia(fn (Assert $page) => $page->has('news', 1)->where('news.0.child', $this->ahmad->id));
});

test('leave follows the switch for absence until the madrasa decides about it', function () {
    ($this->rules)(['tell_absent' => false]);
    ($this->mark)('leave');
    expect(($this->logs)())->toHaveCount(0);
    ($this->rules)(['tell_absent' => false, 'tell_leave' => true]);
    ($this->mark)('present');
    ($this->mark)('leave');
    expect(($this->logs)()->sole()->alert_type)->toBe('leave_today');
});

test('attendance of teachers and staff never sends a message', function (string $status) {
    // The colleague is also a parent here, so that nothing can slip through either role.
    ['tenant' => $tenant, 'owner' => $owner, 'teacher' => $teacher] = $this->madrasa;
    $this->guardian->forceFill(['user_id' => $teacher->id])->save();
    foreach ([$teacher, member($tenant, Tenant::ROLE_MEMBER)] as $person) {
        openAs($owner, $tenant)->post('/admin/attendance/staff', ['date' => '2026-03-10', 'session' => 'morning', 'attendance' => [['user_id' => $person->id, 'status' => $status]]])
            ->assertSessionHasNoErrors();
    }
    expect(StaffAttendance::withoutGlobalScopes()->where('status', $status)->count())->toBe(2)
        ->and(($this->logs)())->toHaveCount(0)
        ->and(DB::table('notifications')->count())->toBe(0);
})->with(['late', 'absent', 'leave']);

test('parents are told once of an absence, also after it was corrected and set again', function () {
    ($this->rules)([]);
    ($this->mark)('absent');
    ($this->mark)('present');
    ($this->mark)('absent');
    expect(($this->logs)())->toHaveCount(1)->first()->status->toBe('sent')->first()->alert_type->toBe('absent_today')
        ->and(DB::table('notifications')->where('notifiable_id', $this->parent->id)->count())->toBe(1);

    openAs($this->parent, $this->madrasa['tenant'])->get('/parent/dashboard')->assertInertia(fn (Assert $page) => $page->has('news', 1)->where('news.0.isNew', true)->where('news.0.child', $this->ahmad->id));
    $this->post('/parent/attendance-news/read')->assertRedirect();
    $this->get('/parent/dashboard')->assertInertia(fn (Assert $page) => $page->where('news.0.isNew', false));
});

test('the office hears of repeated absence, and the parent gets one message for it', function () {
    ($this->rules)(['tell_consecutive' => true, 'consecutive_threshold' => 3, 'absent_threshold' => 3]);
    attended($this->ahmad, '2026-03-08', 'absent');
    attended($this->ahmad, '2026-03-09', 'absent');
    ($this->mark)('absent');
    expect(($this->logs)())->toHaveCount(1)->first()->alert_type->toBe('consecutive')->first()->occurrences->toBe(3)
        ->and(DB::table('notifications')->where('notifiable_id', $this->madrasa['owner']->id)->count())->toBe(1);
});

test('the parent reads first what happened that day, and after it how often that was', function () {
    ($this->rules)(['tell_repeated' => true, 'absent_threshold' => 2]);
    ($this->mark)('absent');
    ($this->mark)('absent', ['session' => 'evening']);

    $said = DB::table('notifications')->where('notifiable_id', $this->parent->id)->pluck('data')->map(fn (string $data): array => json_decode($data, true));
    expect($said->pluck('title')->unique()->all())->toBe(['Absent today'])
        ->and($said->pluck('message')->all())->toContain('Ahmad was marked absent on 10 March 2026 (Evening). Absences in the last 30 days: 2.');
    $office = DB::table('notifications')->where('notifiable_id', $this->madrasa['owner']->id)->pluck('data')->map(fn (string $data): array => json_decode($data, true));
    expect($office->pluck('title')->all())->toContain('Repeated attendance issue');
});

test('late, early leaving and a low percentage follow the limits of the madrasa', function () {
    ($this->rules)(['tell_late' => true]);
    ($this->mark)('late');
    expect(($this->logs)()->pluck('alert_type')->all())->toBe(['late_today']);

    // No limit, no judgement.
    foreach (range(1, 9) as $day) {
        attended($this->bilal, "2026-03-0{$day}", $day < 6 ? 'absent' : 'present');
    }
    owned($this->madrasa['tenant'], StudentGuardian::class, ['student_id' => $this->bilal->id, 'user_id' => $this->parent->id, 'name' => 'Father', 'relationship' => 'father', 'can_receive_attendance_alerts' => true]);
    $mark = fn (string $session) => openAs($this->madrasa['owner'], $this->madrasa['tenant'])->post('/admin/attendance', marks([[$this->bilal, 'present']], ['session' => $session]))->assertSessionHasNoErrors();
    $mark('morning');
    expect(($this->logs)())->toHaveCount(1);
    ($this->rules)(['tell_low' => true, 'low_percent' => 75, 'low_min_sessions' => 5]);
    $mark('evening');
    expect(($this->logs)()->pluck('alert_type')->all())->toBe(['late_today', 'low']);
});

test('old registers, inactive students and guardians who said no are not told', function () {
    ($this->rules)([]);
    ($this->mark)('absent', ['date' => '2026-03-09']);
    expect(($this->logs)())->toHaveCount(0);
    $this->guardian->forceFill(['can_receive_attendance_alerts' => false])->save();
    ($this->mark)('absent');
    expect(($this->logs)()->sole())->status->toBe('skipped')->delivery_results->toBe(['reason' => 'no_guardian'])
        ->and(DB::table('notifications')->where('notifiable_id', $this->parent->id)->count())->toBe(0);
});

test('a message counts as sent only when the provider took it, and a retry does not repeat a channel', function () {
    ($this->rules)(['whatsapp_enabled' => true]);
    Http::fakeSequence('graph.facebook.com/*')->push([], 400)->push(['messages' => []], 200);
    ($this->mark)('absent');
    $log = ($this->logs)()->sole();
    expect($log)->status->toBe('partial')->and($log->delivery_results['whatsapp']['ok'])->toBeFalse()->and($log->delivery_results['app']['ok'])->toBeTrue();
    Http::assertSent(fn (Request $request): bool => $request['to'] === '+923001234567');

    $url = "/admin/settings/attendance-alerts/{$log->id}/retry";
    openAs($this->madrasa['teacher'], $this->madrasa['tenant'])->post($url)->assertForbidden();
    openAs($this->madrasa['owner'], $this->madrasa['tenant'])->post($url)->assertSessionHasNoErrors();
    expect($log->fresh())->status->toBe('sent')->attempts->toBe(2)
        ->and(DB::table('notifications')->where('notifiable_id', $this->parent->id)->count())->toBe(1);
    $this->post($url)->assertUnprocessable();
    $foreign = attendanceMadrasa('Other Madrasa');
    openAs($foreign['owner'], $foreign['tenant'])->post($url)->assertNotFound();
});

test('a channel that is not set up cannot be switched on', function () {
    $form = ['enabled' => true, 'late_threshold' => 3, 'absent_threshold' => 2, 'lookback_days' => 30, 'consecutive_threshold' => 3, 'low_percent' => null, 'low_min_sessions' => 10,
        ...array_fill_keys(['report_weekly', 'report_monthly', 'tell_absent', 'tell_late', 'tell_leave', 'tell_early', 'tell_repeated', 'tell_consecutive', 'tell_low', 'app_enabled', 'email_enabled', 'whatsapp_enabled', 'sms_enabled'], false)];
    openAs($this->madrasa['owner'], $this->madrasa['tenant'])->patch('/admin/settings/attendance-alerts', $form)->assertSessionHasErrors('channels');
    $this->patch('/admin/settings/attendance-alerts', [...$form, 'sms_enabled' => true])->assertSessionHasErrors('sms_enabled');
    $this->patch('/admin/settings/attendance-alerts', [...$form, 'tell_low' => true, 'app_enabled' => true])->assertSessionHasErrors('low_percent');
    $this->patch('/admin/settings/attendance-alerts', [...$form, 'app_enabled' => true])->assertSessionHasNoErrors();
    expect($this->madrasa['tenant']->fresh()->attendance_alert_settings['app_enabled'])->toBeTrue();
    // Reports need a channel too, also while the alerts are off.
    $this->patch('/admin/settings/attendance-alerts', [...$form, 'enabled' => false, 'report_weekly' => true])->assertSessionHasErrors('channels');
});

<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Attendance;
use App\Models\AttendanceScan;
use App\Models\StaffAttendance;
use App\Models\Tenant;
use App\Services\AttendanceQrCredentialService;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->madrasa = attendanceMadrasa('Scan Madrasa', [
        'sessions' => [daySession('morning', '08:00', '12:00'), daySession('evening', '14:00', '17:00')],
        'open_before' => 30, 'late_after' => 15, 'half_day_after' => 90, 'early_leave' => 10, 'half_day_before' => 120,
    ]);
    $this->ahmad = $this->madrasa['students'][0];
    $this->card = function (string $type, int $id): string {
        $service = app(AttendanceQrCredentialService::class);

        return $service->token($service->issue($this->madrasa['tenant']->id, $type, $id));
    };
    $this->token = ($this->card)('student', $this->ahmad->id);
    $this->at = fn (string $time) => $this->travelTo(CarbonImmutable::parse("2026-03-10 {$time}", 'Asia/Karachi'));
    $this->scan = fn (array $more = []) => openAs($this->madrasa['owner'], $this->madrasa['tenant'])
        ->post('/attendance/qr/scan', ['token' => $this->token, 'session' => 'morning', ...$more]);
});

test('the time of arrival decides between present, late and half day', function (string $time, string $status) {
    ($this->at)($time);
    ($this->scan)()->assertSessionHasNoErrors()->assertSessionHas('scan.outcome', 'recorded')->assertSessionHas('scan.status', $status)->assertSessionHas('scan.checkIn', $time);

    expect(Attendance::withoutGlobalScopes()->sole())->status->toBe($status)->source->toBe('qr');
})->with([['07:45', 'present'], ['08:15', 'present'], ['08:16', 'late'], ['09:30', 'late'], ['09:31', 'half_day']]);

test('a card is refused before the session opens and after it ends', function () {
    ($this->at)('07:29');
    ($this->scan)()->assertSessionHasErrors('token');
    ($this->at)('12:01');
    ($this->scan)()->assertSessionHasErrors('token');
    expect(Attendance::withoutGlobalScopes()->count())->toBe(0)
        ->and(AttendanceScan::withoutGlobalScopes()->orderBy('id')->pluck('reason')->all())->toBe(['too_early', 'closed']);

    $this->madrasa['tenant']->forceFill(['attendance_settings' => [...$this->madrasa['tenant']->attendance_settings, 'scan_after_close' => true]])->save();
    ($this->scan)()->assertSessionHas('scan.status', 'half_day');
});

test('leaving is recorded once, tells who left early, and can make a half day', function () {
    ($this->scan)(['direction' => 'out'])->assertSessionHasErrors('token');
    ($this->scan)();
    ($this->at)('11:00');
    ($this->scan)(['direction' => 'out'])->assertSessionHas('scan.outcome', 'left')->assertSessionHas('scan.leftEarly', true)->assertSessionHas('scan.status', 'present');
    ($this->at)('11:55');
    ($this->scan)(['direction' => 'out'])->assertSessionHas('scan.outcome', 'duplicate')->assertSessionHas('scan.checkOut', '11:00');

    $bilal = $this->madrasa['students'][1];
    $this->token = ($this->card)('student', $bilal->id);
    ($this->at)('08:10');
    ($this->scan)();
    ($this->at)('09:30');
    ($this->scan)(['direction' => 'out'])->assertSessionHas('scan.status', 'half_day');
});

test('scanning again changes nothing and is written down as a duplicate', function () {
    ($this->scan)();
    ($this->at)('09:00');
    ($this->scan)()->assertSessionHas('scan.outcome', 'duplicate')->assertSessionHas('scan.checkIn', '08:10');

    expect(Attendance::withoutGlobalScopes()->count())->toBe(1)
        ->and(AttendanceScan::withoutGlobalScopes()->orderBy('id')->pluck('outcome')->all())->toBe(['recorded', 'duplicate'])
        ->and(AttendanceScan::withoutGlobalScopes()->first())->student_id->toBe($this->ahmad->id)->scanned_by->toBe($this->madrasa['owner']->id);
});

test('unknown, replaced and foreign cards are refused, and the log never holds the card code', function () {
    $old = $this->token;
    app(AttendanceQrCredentialService::class)->rotate($this->madrasa['tenant']->id, 'student', $this->ahmad->id);
    ($this->scan)()->assertSessionHasErrors('token');
    $this->token = str_repeat('x', 43);
    ($this->scan)()->assertSessionHasErrors('token');
    $home = $this->madrasa;
    $foreign = attendanceMadrasa('Foreign Madrasa');
    $service = app(AttendanceQrCredentialService::class);
    $this->token = $service->token($service->issue($foreign['tenant']->id, 'student', $foreign['students'][0]->id));
    $this->madrasa = $home;
    ($this->scan)()->assertSessionHasErrors('token');

    expect(Attendance::withoutGlobalScopes()->count())->toBe(0)
        ->and(AttendanceScan::withoutGlobalScopes()->pluck('reason')->unique()->all())->toBe(['invalid_card'])
        ->and(json_encode(AttendanceScan::withoutGlobalScopes()->get()))->not->toContain($old)->not->toContain($foreign['students'][0]->name);
});

test('the desk decides whose cards it takes, and the settings can switch cards off', function () {
    ($this->scan)(['mode' => 'staff'])->assertSessionHasErrors('token');
    $this->madrasa['tenant']->forceFill(['attendance_settings' => ['scan_students' => false]])->save();
    ($this->scan)()->assertSessionHasErrors('token');
    openAs($this->madrasa['owner'], $this->madrasa['tenant'])->post('/attendance/qr/manual', ['type' => 'student', 'id' => $this->ahmad->id])->assertSessionHasErrors();

    expect(Attendance::withoutGlobalScopes()->count())->toBe(0);
});

test('a teacher scans the own class today, and only the office an earlier day', function () {
    $teacher = $this->madrasa['teacher'];
    openAs($teacher, $this->madrasa['tenant'])->post('/attendance/qr/scan', ['token' => $this->token, 'session' => 'morning', 'date' => '2026-03-09'])->assertSessionHasErrors('token');
    $this->post('/attendance/qr/scan', ['token' => ($this->card)('student', $this->madrasa['stranger']->id), 'session' => 'morning'])->assertSessionHasErrors('token');
    $this->post('/attendance/qr/scan', ['token' => $this->token, 'session' => 'morning'])->assertSessionHas('scan.outcome', 'recorded');
    ($this->scan)(['date' => '2026-03-09'])->assertSessionHas('scan.status', 'present');

    expect(Attendance::withoutGlobalScopes()->count())->toBe(2)
        ->and(Attendance::withoutGlobalScopes()->whereDate('date', '2026-03-09')->sole()->check_in)->toBeNull();
});

test('staff cards write staff attendance and never touch students', function () {
    $teacher = $this->madrasa['teacher'];
    $this->token = ($this->card)('user', $teacher->id);
    ($this->at)('08:40');
    ($this->scan)()->assertSessionHas('scan.kind', 'staff')->assertSessionHas('scan.status', 'late');

    expect(StaffAttendance::withoutGlobalScopes()->sole())->user_id->toBe($teacher->id)->status->toBe('late')
        ->and(Attendance::withoutGlobalScopes()->count())->toBe(0);
    openAs($teacher, $this->madrasa['tenant'])->post('/attendance/qr/scan', ['token' => $this->token, 'session' => 'morning'])->assertSessionHasErrors('token');
});

test('the scanner page shows the desk and only scans this person may see', function () {
    ($this->scan)();
    $this->get('/attendance/scan')->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/attendance/scan')
        ->where('sessions.0.state', 'open')->where('sessions.1.state', 'early')->has('recent', 1)->where('recent.0.name', 'Ahmad'));
    $other = member($this->madrasa['tenant'], Tenant::ROLE_STAFF);
    openAs($other, $this->madrasa['tenant'])->get('/attendance/scan')->assertInertia(fn (Assert $page) => $page->has('recent', 0));
    openAs(member($this->madrasa['tenant'], Tenant::ROLE_STUDENT), $this->madrasa['tenant'])->get('/attendance/scan')->assertForbidden();
});

test('a page that refreshes itself does not use up the answer to a scan', function () {
    $partial = ['X-Inertia' => 'true', 'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()), 'X-Inertia-Partial-Component' => 'admin/attendance/scan', 'X-Inertia-Partial-Data' => 'recent'];
    $this->token = 'wrong';

    ($this->scan)()->assertSessionHasErrors('token');
    $this->get('/attendance/scan', [...$partial, 'X-Refresh' => '1'])->assertOk()->assertJsonPath('props.recent', []);
    expect(session('_flash.old'))->toContain('errors');
    // Any other request takes the answer away with it.
    $this->get('/attendance/scan', $partial)->assertOk();
    expect(session('_flash.old'))->toBe([]);
});

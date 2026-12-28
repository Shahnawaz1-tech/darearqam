<?php

use App\Models\Attendance;
use App\Models\AttendanceQrCredential;
use App\Models\AttendanceScan;
use App\Models\Branch;
use App\Models\StaffAttendance;
use App\Models\Tenant;
use App\Services\AttendanceQrCredentialService;
use App\Support\Barcode;
use Inertia\Testing\AssertableInertia as Assert;
use Mpdf\Barcode\Code128;

beforeEach(function () {
    $this->madrasa = attendanceMadrasa(settings: ['sessions' => [daySession('morning', '08:00', '12:00')], 'card_months' => 12]);
    ['tenant' => $this->tenant, 'owner' => $this->owner, 'teacher' => $this->teacher] = $this->madrasa;
    $this->ahmad = $this->madrasa['students'][0];
    $this->card = fn (string $type, int $id): AttendanceQrCredential => app(AttendanceQrCredentialService::class)->issue($this->tenant->id, $type, $id);
    $this->scan = fn (string $code) => openAs($this->owner, $this->tenant)->post('/attendance/qr/scan', ['token' => $code, 'session' => 'morning']);
});

test('the barcode on a card marks the same person as the code, and only once', function () {
    $card = ($this->card)('student', $this->ahmad->id);
    expect($card->barcode)->toMatch('/^\d{20}$/')->not->toContain((string) $this->ahmad->admission_number);
    ($this->scan)($card->barcode)->assertSessionHasNoErrors()->assertSessionHas('scan.outcome', 'recorded');
    ($this->scan)(app(AttendanceQrCredentialService::class)->token($card))->assertSessionHas('scan.outcome', 'duplicate');
    expect(Attendance::withoutGlobalScopes()->count())->toBe(1);
    // The card of a teacher goes into the attendance of staff.
    ($this->scan)(($this->card)('user', $this->teacher->id)->barcode)->assertSessionHas('scan.outcome', 'recorded');
    expect(StaffAttendance::withoutGlobalScopes()->sole()->user_id)->toBe($this->teacher->id)->and(Attendance::withoutGlobalScopes()->count())->toBe(1);
});

test('unknown numbers and the cards of another madrasa are refused', function () {
    ($this->scan)('12345678901234567890')->assertSessionHasErrors('token');
    ($this->scan)('1234')->assertSessionHasErrors('token');
    $other = attendanceMadrasa('Other Madrasa', ['sessions' => [daySession('morning', '08:00', '12:00')]]);
    $foreign = app(AttendanceQrCredentialService::class)->issue($other['tenant']->id, 'student', $other['students'][0]->id);
    ($this->scan)($foreign->barcode)->assertSessionHasErrors('token');
    expect(Attendance::withoutGlobalScopes()->count())->toBe(0);
});

test('a card is valid for the months of the settings and then refused', function () {
    $card = ($this->card)('student', $this->ahmad->id);
    expect($card->expires_on->toDateString())->toBe('2027-03-10');
    $card->update(['expires_on' => '2026-03-09']);
    ($this->scan)($card->barcode)->assertSessionHasErrors('token');
    expect(AttendanceScan::withoutGlobalScopes()->sole()->reason)->toBe('expired_card')->and(Attendance::withoutGlobalScopes()->count())->toBe(0);
    // The last day still counts.
    $card->update(['expires_on' => '2026-03-10']);
    ($this->scan)($card->barcode)->assertSessionHas('scan.outcome', 'recorded');
});

test('a blocked card stays blocked until the office opens it, and a new card ends the old one', function () {
    $card = ($this->card)('student', $this->ahmad->id);
    openAs($this->owner, $this->tenant)->post("/admin/attendance/id-cards/student/{$this->ahmad->id}/block", ['blocked' => true])->assertSessionHasNoErrors();
    ($this->scan)($card->barcode)->assertSessionHasErrors('token');
    expect(AttendanceScan::withoutGlobalScopes()->sole()->reason)->toBe('blocked_card');
    // Looking at the cards does not open it again.
    $this->get('/admin/attendance/id-cards')->assertOk();
    ($this->scan)($card->barcode)->assertSessionHasErrors('token');
    $this->post("/admin/attendance/id-cards/student/{$this->ahmad->id}/block", ['blocked' => false])->assertSessionHasNoErrors();
    ($this->scan)($card->barcode)->assertSessionHas('scan.outcome', 'recorded');

    $old = $card->barcode;
    $this->post("/admin/attendance/id-cards/student/{$this->ahmad->id}/reissue")->assertSessionHasNoErrors();
    expect($card->fresh()->barcode)->not->toBe($old);
    ($this->scan)($old)->assertSessionHasErrors('token');
});

test('only the office of the own branch blocks cards', function () {
    [$here, $there] = [Branch::factory()->create(['tenant_id' => $this->tenant->id]), Branch::factory()->create(['tenant_id' => $this->tenant->id])];
    $admin = member($this->tenant, Tenant::ROLE_BRANCH_ADMIN, $here);
    $mine = member($this->tenant, Tenant::ROLE_STAFF, $here);
    $theirs = member($this->tenant, Tenant::ROLE_STAFF, $there);
    openAs($admin, $this->tenant)->post("/admin/attendance/id-cards/staff/{$mine->id}/block", ['blocked' => true])->assertSessionHasNoErrors();
    $this->post("/admin/attendance/id-cards/staff/{$theirs->id}/block", ['blocked' => true])->assertForbidden();
    $this->post("/admin/attendance/id-cards/student/{$this->ahmad->id}/block", ['blocked' => true])->assertForbidden();
    openAs($this->teacher, $this->tenant)->post("/admin/attendance/id-cards/staff/{$mine->id}/block", ['blocked' => false])->assertForbidden();
    expect(AttendanceQrCredential::withoutGlobalScopes()->sole())->subject_id->toBe($mine->id)->blocked_at->not->toBeNull();
});

test('the pages with cards show the barcode and until when a card is valid', function () {
    openAs($this->owner, $this->tenant)->get('/admin/attendance/id-cards')->assertInertia(fn (Assert $page) => $page
        ->has('people.data.0.barcodeSvg')->where('people.data.0.expires_on', '2027-03-10')->where('people.data.0.is_blocked', false));
});

test('the bars are the ones of the standard', function (string $digits) {
    $theirs = new Code128($digits, 'C');
    $bars = implode('', array_map(fn (array $bar): string => (string) $bar['w'], $theirs->getData()['bcode']));
    // Theirs ends with gaps of no width.
    expect(Barcode::widths($digits))->toBe(rtrim($bars, '0'));
})->with(['00', '12345678901234567890', '99998888777766665555', '05060708091011121314']);

test('letters and odd numbers do not fit', fn () => Barcode::widths('123'))->throws(InvalidArgumentException::class);

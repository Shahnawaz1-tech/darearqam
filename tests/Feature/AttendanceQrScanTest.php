<?php

use App\Models\Attendance;
use App\Models\MadrasaClass;
use App\Models\StaffAttendance;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AttendanceQrCredentialService;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

function qrUse(Tenant $tenant): void
{
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
}

function qrMember(Tenant $tenant, string $role): User
{
    $user = User::factory()->create();
    $tenant->users()->attach($user->id, ['role' => $role]);

    return $user;
}

/** @return array{tenant: Tenant, admin: User, student: Student, token: string} */
function qrSchool(string $name = 'QR School'): array
{
    $tenant = Tenant::create(['name' => $name]);
    $admin = qrMember($tenant, Tenant::ROLE_OWNER);
    qrUse($tenant);
    $class = MadrasaClass::create(['name' => 'Class One', 'type' => 'general', 'session' => '2026', 'is_active' => true]);
    $student = Student::create(['name' => 'Ahmad Ali', 'class_id' => $class->id, 'gender' => 'male', 'status' => 'active', 'admission_number' => 'A-1']);

    return ['tenant' => $tenant, 'admin' => $admin, 'student' => $student, 'token' => qrToken($tenant, 'student', $student->id)];
}

/** A real issued token. The first letters are forced so the test never passes by chance. */
function qrToken(Tenant $tenant, string $type, int $id): string
{
    $service = app(AttendanceQrCredentialService::class);
    $credential = $service->issue((int) $tenant->id, $type, $id);
    $token = 'Zq'.substr($service->token($credential), 2);
    $credential->update(['token_hash' => hash('sha256', $token), 'token_encrypted' => $token]);

    return $token;
}

function qrScan(User $actor, Tenant $tenant, string $token, string $route = 'attendance.qr.scan')
{
    return test()->actingAs($actor)->withSession(['current_tenant_id' => $tenant->id])
        ->post(route($route), ['token' => $token]);
}

function qrAttendanceCount(Tenant $tenant): int
{
    qrUse($tenant);

    return Attendance::query()->count();
}

test('an issued card records attendance once', function () {
    ['tenant' => $tenant, 'admin' => $admin, 'token' => $token] = qrSchool();

    qrScan($admin, $tenant, $token)->assertSessionHasNoErrors()->assertRedirect();
    qrScan($admin, $tenant, $token)->assertSessionHasNoErrors()->assertRedirect();

    expect(qrAttendanceCount($tenant))->toBe(1);
});

test('a card that encodes the verification link can be scanned', function () {
    ['tenant' => $tenant, 'admin' => $admin, 'token' => $token] = qrSchool();

    qrScan($admin, $tenant, route('documents.verify-id-card', ['token' => $token]))->assertSessionHasNoErrors();

    expect(qrAttendanceCount($tenant))->toBe(1);
});

test('a reissued card stops the old one', function () {
    ['tenant' => $tenant, 'admin' => $admin, 'student' => $student, 'token' => $token] = qrSchool();
    app(AttendanceQrCredentialService::class)->rotate((int) $tenant->id, 'student', $student->id);

    qrScan($admin, $tenant, $token)->assertSessionHasErrors(['token' => 'This card is not valid. It may have been replaced.']);

    expect(qrAttendanceCount($tenant))->toBe(0);
});

test('a card from another madrasa is refused', function () {
    ['token' => $foreignToken, 'tenant' => $foreign] = qrSchool('Other School');
    ['tenant' => $tenant, 'admin' => $admin] = qrSchool();

    qrScan($admin, $tenant, $foreignToken)->assertSessionHasErrors(['token' => 'This card is not valid. It may have been replaced.']);

    expect(qrAttendanceCount($tenant))->toBe(0)->and(qrAttendanceCount($foreign))->toBe(0);
});

test('an inactive student is refused', function () {
    ['tenant' => $tenant, 'admin' => $admin, 'student' => $student, 'token' => $token] = qrSchool();
    qrUse($tenant);
    $student->update(['status' => 'inactive']);

    qrScan($admin, $tenant, $token)->assertSessionHasErrors(['token' => 'This person is not active.']);

    expect(qrAttendanceCount($tenant))->toBe(0);
});

test('a teacher not assigned to the class is refused', function () {
    ['tenant' => $tenant, 'token' => $token] = qrSchool();

    qrScan(qrMember($tenant, Tenant::ROLE_STAFF), $tenant, $token)->assertSessionHasErrors('token');

    expect(qrAttendanceCount($tenant))->toBe(0);
});

test('students cannot check themselves in', function () {
    ['tenant' => $tenant, 'student' => $student, 'token' => $token] = qrSchool();
    $user = qrMember($tenant, Tenant::ROLE_STUDENT);
    qrUse($tenant);
    $student->update(['user_id' => $user->id]);

    qrScan($user, $tenant, $token, 'student.attendance.check-in')->assertSessionHasErrors('token');

    expect(qrAttendanceCount($tenant))->toBe(0);
});

test('a teacher cannot check in with their own staff card, but an admin can scan it', function () {
    ['tenant' => $tenant, 'admin' => $admin] = qrSchool();
    $teacher = qrMember($tenant, Tenant::ROLE_STAFF);
    $token = qrToken($tenant, 'user', $teacher->id);

    qrScan($teacher, $tenant, $token)->assertSessionHasErrors('token');
    qrUse($tenant);
    expect(StaffAttendance::query()->count())->toBe(0);

    qrScan($admin, $tenant, $token)->assertSessionHasNoErrors()->assertRedirect();
    qrUse($tenant);
    expect(StaffAttendance::query()->count())->toBe(1);
});

test('a guest can verify an active student card and nothing else', function () {
    ['tenant' => $tenant, 'student' => $student, 'token' => $token] = qrSchool();
    app(TenantContext::class)->initialize(new Collection, null);

    $this->get(route('documents.verify-id-card', ['token' => $token]))
        ->assertOk()->assertSee('Ahmad Ali')->assertSee('Class One')->assertSee('QR School');
    $this->get(route('documents.verify-id-card', ['token' => str_repeat('a', 64)]))->assertNotFound();

    app(AttendanceQrCredentialService::class)->rotate((int) $tenant->id, 'student', $student->id);
    $this->get(route('documents.verify-id-card', ['token' => $token]))->assertNotFound();
});

test('a signed in member of another madrasa sees the same verification page', function () {
    ['token' => $token] = qrSchool('Card School');
    ['tenant' => $tenant, 'admin' => $admin] = qrSchool('Viewer School');

    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('documents.verify-id-card', ['token' => $token]))
        ->assertOk()->assertSee('Card School')->assertSee('Class One');
});

function qrSearch(User $actor, Tenant $tenant, string $search)
{
    return test()->actingAs($actor)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('attendance.qr.scan-page', ['search' => $search]));
}

function qrManual(User $actor, Tenant $tenant, string $type, int $id)
{
    return test()->actingAs($actor)->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('attendance.qr.manual'), ['type' => $type, 'id' => $id]);
}

test('a scan reports who was recorded', function () {
    ['tenant' => $tenant, 'admin' => $admin, 'token' => $token] = qrSchool();

    qrScan($admin, $tenant, $token)
        ->assertSessionHas('scan.outcome', 'recorded')
        ->assertSessionHas('scan.name', 'Ahmad Ali')
        ->assertSessionHas('scan.identifier', 'A-1')
        ->assertSessionHas('scan.className', 'Class One')
        ->assertSessionHas('scan.status', 'present')
        ->assertSessionHas('scan.recordedBy', $admin->name);

    qrScan($admin, $tenant, $token)->assertSessionHas('scan.outcome', 'duplicate');
});

test('a scan does not overwrite an absent record and says so', function () {
    ['tenant' => $tenant, 'admin' => $admin, 'token' => $token] = qrSchool();
    qrScan($admin, $tenant, $token);
    qrUse($tenant);
    Attendance::query()->update(['status' => 'absent']);

    qrScan($admin, $tenant, $token)
        ->assertSessionHas('scan.outcome', 'unchanged')
        ->assertSessionHas('scan.status', 'absent');

    qrUse($tenant);
    expect(Attendance::query()->sole()->status)->toBe('absent');
});

test('an operator can find a student by name and record them without a card', function () {
    ['tenant' => $tenant, 'admin' => $admin, 'student' => $student] = qrSchool();

    qrSearch($admin, $tenant, 'Ahm')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('admin/attendance/scan')
        ->has('matches', 1)
        ->where('matches.0.id', $student->id)
        ->where('matches.0.type', 'student'));

    qrManual($admin, $tenant, 'student', $student->id)->assertSessionHas('scan.outcome', 'recorded');

    expect(qrAttendanceCount($tenant))->toBe(1);
});

test('search needs two letters and never shows another madrasa', function () {
    qrSchool('Other School');
    ['tenant' => $tenant, 'admin' => $admin] = qrSchool();

    qrSearch($admin, $tenant, 'A')->assertInertia(fn (Assert $page) => $page->has('matches', 0));
    qrSearch($admin, $tenant, 'Ahmad')->assertInertia(fn (Assert $page) => $page->has('matches', 1));
});

test('a teacher finds and records only students of assigned classes', function () {
    ['tenant' => $tenant, 'student' => $student] = qrSchool();
    $teacher = qrMember($tenant, Tenant::ROLE_STAFF);

    qrSearch($teacher, $tenant, 'Ahmad')->assertInertia(fn (Assert $page) => $page->has('matches', 0));
    qrManual($teacher, $tenant, 'student', $student->id)->assertSessionHasErrors('token');
    expect(qrAttendanceCount($tenant))->toBe(0);

    DB::table('teacher_class')->insert(['tenant_id' => $tenant->id, 'user_id' => $teacher->id, 'class_id' => $student->class_id, 'created_at' => now(), 'updated_at' => now()]);

    qrSearch($teacher, $tenant, 'Ahmad')->assertInertia(fn (Assert $page) => $page->has('matches', 1));
    qrManual($teacher, $tenant, 'student', $student->id)->assertSessionHas('scan.outcome', 'recorded');
});

test('a branch admin with no branch finds and records nobody', function () {
    ['tenant' => $tenant, 'student' => $student] = qrSchool();
    $branchAdmin = qrMember($tenant, Tenant::ROLE_BRANCH_ADMIN);

    qrSearch($branchAdmin, $tenant, 'Ahmad')->assertInertia(fn (Assert $page) => $page->has('matches', 0));
    qrManual($branchAdmin, $tenant, 'student', $student->id)->assertSessionHasErrors('token');
    expect(qrAttendanceCount($tenant))->toBe(0);
});

test('a teacher cannot search for or record staff', function () {
    ['tenant' => $tenant] = qrSchool();
    $teacher = qrMember($tenant, Tenant::ROLE_STAFF);
    $teacher->update(['name' => 'Bilal Teacher']);

    qrSearch($teacher, $tenant, 'Bilal')->assertInertia(fn (Assert $page) => $page->has('matches', 0));
    qrManual($teacher, $tenant, 'staff', $teacher->id)->assertSessionHasErrors('token');

    qrUse($tenant);
    expect(StaffAttendance::query()->count())->toBe(0);
});

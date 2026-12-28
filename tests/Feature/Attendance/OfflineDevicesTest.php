<?php

use App\Models\Branch;
use App\Models\Madrasa;
use App\Models\MadrasaClass;
use App\Models\OfflineAccessDevice;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->madrasa = attendanceMadrasa();
    $this->id = (string) Str::uuid();
    $this->enroll = fn (User $user, array $classes, array $more = []) => openAs($user, $this->madrasa['tenant'])
        ->postJson('/offline/enroll', ['device_id' => $this->id, 'class_ids' => $classes, ...$more]);
    $this->copy = fn (User $user, ?string $id = null) => openAs($user, $this->madrasa['tenant'])->getJson('/offline/devices/'.($id ?? $this->id).'/copy');
});

test('the page shows the own devices by name, with their classes, and how many students a class has', function () {
    ($this->enroll)($this->madrasa['teacher'], [$this->madrasa['class']->id], ['name' => ' My phone '])->assertOk();

    openAs($this->madrasa['teacher'], $this->madrasa['tenant'])->get('/offline/setup')->assertInertia(fn (Assert $page) => $page
        ->has('classes', 1)->where('classes.0.students', 3)->where('profile.canRecordAttendance', true)
        ->has('existingDevices', 1)->where('existingDevices.0.name', 'My phone')->where('existingDevices.0.classes', ['Ula'])
        ->where('historyUrl', '/teacher/attendance/offline'));
    openAs($this->madrasa['owner'], $this->madrasa['tenant'])->get('/offline/setup')->assertInertia(fn (Assert $page) => $page
        ->has('classes', 2)->has('existingDevices', 0)->where('historyUrl', '/admin/attendance/offline'));
});

test('a device is prepared again without losing its name or when it last sent something', function () {
    ($this->enroll)($this->madrasa['teacher'], [$this->madrasa['class']->id], ['name' => 'My phone'])->assertOk();
    OfflineAccessDevice::query()->sole()->update(['last_sync_at' => now()->subHour()]);
    ($this->enroll)($this->madrasa['teacher'], [$this->madrasa['class']->id])->assertOk();

    expect(OfflineAccessDevice::query()->sole())->name->toBe('My phone')->last_sync_at->not->toBeNull();
});

test('people rename their own devices and nobody else', function () {
    ($this->enroll)($this->madrasa['teacher'], [$this->madrasa['class']->id])->assertOk();
    $url = "/offline/devices/{$this->id}";

    openAs($this->madrasa['owner'], $this->madrasa['tenant'])->patch($url, ['name' => 'Taken'])->assertNotFound();
    openAs($this->madrasa['teacher'], $this->madrasa['tenant'])->patch($url, ['name' => ''])->assertSessionHasErrors('name');
    $this->patch($url, ['name' => str_repeat('a', 61)])->assertSessionHasErrors('name');
    $this->patch($url, ['name' => 'Office computer'])->assertSessionHas('success');
    expect(OfflineAccessDevice::query()->sole()->name)->toBe('Office computer');

    $this->delete($url);
    $this->patch($url, ['name' => 'Gone'])->assertNotFound();
});

test('a copy is brought up to date only for the signed-in person of the device', function () {
    ($this->enroll)($this->madrasa['teacher'], [$this->madrasa['class']->id])->assertOk();
    attended($this->madrasa['students'][0], '2026-03-10', 'late');

    ($this->copy)($this->madrasa['teacher'])->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('snapshot.attendance.0.status', 'late')->assertJsonMissingPath('deviceToken')
        ->assertJsonPath('snapshot.userName', $this->madrasa['teacher']->name)->assertJsonPath('snapshot.locale', 'en');
    ($this->copy)($this->madrasa['owner'])->assertNotFound();
    ($this->copy)($this->madrasa['teacher'], (string) Str::uuid())->assertNotFound();

    $foreign = attendanceMadrasa('Other Madrasa');
    openAs($foreign['owner'], $foreign['tenant'])->getJson("/offline/devices/{$this->id}/copy")->assertNotFound();
    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->getJson("/offline/devices/{$this->id}/copy")->assertUnauthorized();
});

test('a removed, expired or switched off device gets no new copy', function () {
    ($this->enroll)($this->madrasa['teacher'], [$this->madrasa['class']->id])->assertOk();
    $device = OfflineAccessDevice::query()->sole();

    $device->update(['revoked_at' => now()]);
    ($this->copy)($this->madrasa['teacher'])->assertStatus(410);
    $device->update(['revoked_at' => null, 'expires_at' => now()->subMinute()]);
    ($this->copy)($this->madrasa['teacher'])->assertStatus(410);
    $device->update(['expires_at' => now()->addDay()]);
    $this->madrasa['tenant']->forceFill(['attendance_settings' => ['offline_enabled' => false]])->save();
    ($this->copy)($this->madrasa['teacher'])->assertStatus(423);
});

test('a class that was taken from a teacher does not come along any more', function () {
    ($this->enroll)($this->madrasa['teacher'], [$this->madrasa['class']->id])->assertOk();
    DB::table('teacher_class')->delete();

    ($this->copy)($this->madrasa['teacher'])->assertOk()->assertJsonPath('snapshot.classes', [])->assertJsonPath('snapshot.students', []);
});

test('a branch takes only its own students along, not those without a branch', function () {
    $tenant = $this->madrasa['tenant'];
    $parent = Madrasa::create(['name' => 'Parent', 'slug' => 'parent-of-branches']);
    [$own, $other] = Branch::factory()->count(2)->create(['madrasa_id' => $parent->id, 'tenant_id' => $tenant->id])->all();
    $class = owned($tenant, MadrasaClass::class, ['name' => 'Branch class', 'type' => 'general', 'session' => '2026', 'is_active' => true, 'branch_id' => $own->id]);
    foreach (['Own' => $own->id, 'Elsewhere' => $other->id, 'Nowhere' => null] as $name => $branchId) {
        owned($tenant, Student::class, ['name' => $name, 'class_id' => $class->id, 'branch_id' => $branchId, 'status' => 'active']);
    }
    $admin = member($tenant, Tenant::ROLE_BRANCH_ADMIN, $own);

    expect(array_column(($this->enroll)($admin, [$class->id])->assertOk()->json('snapshot.students'), 'name'))->toBe(['Own']);
    openAs($admin, $tenant)->get('/offline/setup')->assertInertia(fn (Assert $page) => $page->has('classes', 1)->where('classes.0.students', 1));
    ($this->enroll)($admin, [$this->madrasa['class']->id])->assertForbidden();
});

test('the copy knows the days off and how far back a day can be marked', function () {
    $this->madrasa['tenant']->forceFill(['attendance_settings' => ['working_days' => [0, 1, 2, 3, 4, 6], 'block_off_days' => true, 'teacher_edit_days' => 2, 'offline_days' => 5]])->save();
    $ofTeacher = ($this->enroll)($this->madrasa['teacher'], [$this->madrasa['class']->id])->assertOk()->json('snapshot');

    // 10 March 2026 is a Tuesday. The Fridays from five days before until the copy ends are off.
    expect($ofTeacher['classes'][0]['daysOff'])->toBe(['2026-03-06' => '', '2026-03-13' => '', '2026-03-20' => ''])
        ->and($ofTeacher['closesDaysOff'])->toBeTrue()->and($ofTeacher['daysBack'])->toBe(2);
    $this->id = (string) Str::uuid();
    expect(($this->enroll)($this->madrasa['owner'], [$this->madrasa['class']->id])->json('snapshot.daysBack'))->toBe(5);
});

test('one busy device does not use up the turn of the others', function () {
    $send = fn (string $token) => $this->postJson('/api/offline/sync', ['device_token' => $token, 'operations' => []]);
    foreach (range(1, 30) as $time) {
        $send(str_repeat('a', 64))->assertUnprocessable();
    }

    $send(str_repeat('a', 64))->assertTooManyRequests();
    $send(str_repeat('b', 64))->assertUnprocessable();
});

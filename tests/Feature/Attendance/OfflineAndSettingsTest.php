<?php

use App\Models\Attendance;
use App\Models\OfflineAccessDevice;
use App\Models\StudentAttendanceHistory;
use App\Models\Tenant;
use App\Services\Attendance\AttendanceSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->madrasa = attendanceMadrasa();
    [$this->ahmad, $this->bilal] = $this->madrasa['students'];
    $this->enroll = fn ($user, array $classes, ?string $device = null) => openAs($user, $this->madrasa['tenant'])->postJson('/offline/enroll', ['device_id' => $device ?? (string) Str::uuid(), 'class_ids' => $classes]);
    $this->token = null;
    $this->operation = fn (array $more = []): array => ['operation_id' => (string) Str::uuid(), 'student_id' => $this->ahmad->id, 'class_id' => $this->ahmad->class_id, 'date' => '2026-03-10', 'session' => 'morning', 'status' => 'present', 'client_recorded_at' => '2026-03-10T03:05:00Z', ...$more];
    $this->sync = fn (array $operations) => $this->postJson('/api/offline/sync', ['device_token' => $this->token, 'operations' => $operations]);
    $this->results = fn (array $operations): array => array_column(($this->sync)($operations)->assertOk()->json('results'), 'status');
});

test('a device gets the own classes only, with the sessions and nothing private', function () {
    ($this->enroll)($this->madrasa['teacher'], [$this->madrasa['other']->id])->assertForbidden();
    $answer = ($this->enroll)($this->madrasa['teacher'], [$this->madrasa['class']->id])->assertOk();
    expect(json_encode($answer->json('snapshot')))->toContain('Ahmad')->not->toContain('Zaid')
        ->and(array_column($answer->json('snapshot.sessions'), 'key'))->toBe(['morning', 'evening'])
        // The server keeps only a fingerprint of the device key.
        ->and(OfflineAccessDevice::query()->sole()->secret_hash)->toBe(hash('sha256', $answer->json('deviceToken')));
});

test('records of a device arrive once and never overwrite', function () {
    $this->token = ($this->enroll)($this->madrasa['teacher'], [$this->madrasa['class']->id])->json('deviceToken');
    attended($this->bilal, '2026-03-10', 'absent');
    $first = ($this->operation)();
    $other = ($this->operation)(['student_id' => $this->bilal->id]);
    $same = ($this->operation)(['student_id' => $this->bilal->id, 'status' => 'absent']);
    expect(($this->results)([$first, $other, $same]))->toBe(['accepted', 'conflict', 'accepted'])
        ->and(($this->results)([$first, $other]))->toBe(['accepted', 'conflict'])
        ->and(Attendance::withoutGlobalScopes()->orderBy('student_id')->pluck('status')->all())->toBe(['present', 'absent'])
        ->and(Attendance::withoutGlobalScopes()->where('student_id', $this->ahmad->id)->sole())->source->toBe('offline')->marked_at->toIso8601ZuluString()->toBe('2026-03-10T03:05:00Z')
        ->and(StudentAttendanceHistory::withoutGlobalScopes()->count())->toBe(1);
});

test('foreign classes, old days, unknown sessions and lost assignments are refused one by one', function () {
    $this->token = ($this->enroll)($this->madrasa['teacher'], [$this->madrasa['class']->id])->json('deviceToken');
    $zaid = $this->madrasa['stranger'];
    expect(($this->results)([
        ($this->operation)(['student_id' => $zaid->id, 'class_id' => $zaid->class_id]),
        ($this->operation)(['student_id' => $zaid->id]),
        ($this->operation)(['date' => '2026-03-11']),
        ($this->operation)(['date' => '2025-12-01']),
        ($this->operation)(['session' => 'midnight']),
        ($this->operation)(),
    ]))->toBe(['rejected', 'rejected', 'rejected', 'rejected', 'rejected', 'accepted']);
    DB::table('teacher_class')->delete();
    expect(($this->results)([($this->operation)(['session' => 'evening'])]))->toBe(['rejected'])
        ->and(Attendance::withoutGlobalScopes()->count())->toBe(1);
});

test('a revoked, expired or switched off device gets nothing in', function () {
    $this->token = ($this->enroll)($this->madrasa['teacher'], [$this->madrasa['class']->id])->json('deviceToken');
    $device = OfflineAccessDevice::query()->sole();
    openAs(member($this->madrasa['tenant'], Tenant::ROLE_STAFF), $this->madrasa['tenant'])->delete("/teacher/attendance/offline/{$device->id}")->assertNotFound();
    $foreign = attendanceMadrasa('Other Madrasa');
    openAs($foreign['owner'], $foreign['tenant'])->delete("/admin/attendance/offline/{$device->id}")->assertNotFound();
    openAs($this->madrasa['owner'], $this->madrasa['tenant'])->delete("/admin/attendance/offline/{$device->id}")->assertSessionHas('success');
    ($this->sync)([($this->operation)()])->assertUnauthorized();

    $device->refresh()->update(['revoked_at' => null, 'expires_at' => now()->subMinute()]);
    ($this->sync)([($this->operation)()])->assertUnauthorized();
    $device->update(['expires_at' => now()->addDay()]);
    $this->madrasa['tenant']->forceFill(['attendance_settings' => ['offline_enabled' => false]])->save();
    ($this->sync)([($this->operation)()])->assertStatus(423);
    ($this->enroll)($this->madrasa['teacher'], [$this->madrasa['class']->id])->assertUnprocessable();
    DB::table('tenant_user')->where('user_id', $this->madrasa['teacher']->id)->update(['suspended_at' => now()]);
    ($this->sync)([($this->operation)()])->assertForbidden();
    expect(Attendance::withoutGlobalScopes()->count())->toBe(0);
});

test('the sync page tells what arrived, to each their own', function () {
    $this->token = ($this->enroll)($this->madrasa['teacher'], [$this->madrasa['class']->id])->json('deviceToken');
    ($this->results)([($this->operation)(), ($this->operation)(['status' => 'late'])]);
    openAs($this->madrasa['owner'], $this->madrasa['tenant'])->get('/admin/attendance/offline')->assertInertia(fn (Assert $page) => $page->component('attendance/offline')
        ->has('devices', 1)->has('operations.data', 2)->where('counts.accepted', 1)->where('counts.conflict', 1));
    openAs(member($this->madrasa['tenant'], Tenant::ROLE_STAFF), $this->madrasa['tenant'])->get('/teacher/attendance/offline')->assertInertia(fn (Assert $page) => $page->has('devices', 0)->has('operations.data', 0));
});

function settingsForm(array $more = []): array
{
    return ['sessions' => [['key' => 'morning', 'name' => '', 'starts' => '08:00', 'ends' => '12:00', 'is_active' => true, 'class_ids' => []], ['key' => null, 'name' => 'After Asr', 'starts' => '16:00', 'ends' => '18:00', 'is_active' => true, 'class_ids' => []]],
        'working_days' => [0, 1, 2, 3, 4, 6], ...array_fill_keys(['block_off_days', 'lock_after_submit', 'reason_required', 'scan_after_close'], false),
        ...array_fill_keys(['bulk_absent', 'teacher_corrections', 'scan_students', 'scan_staff', 'leave_in_percentage', 'offline_enabled'], true),
        'open_before' => 30, 'late_after' => 15, 'half_day_after' => null, 'early_leave' => 0, 'half_day_before' => null, 'submit_by' => 60, 'teacher_edit_days' => 7, 'office_edit_days' => null, 'unmarked' => 'leave', 'offline_days' => 7, 'offline_device_days' => 14, ...$more];
}

test('the office saves the rules; a session with records is never lost', function () {
    $rule = AttendanceSettings::UNMARKED;
    attended($this->ahmad, '2026-03-09', 'present', 'evening');
    openAs($this->madrasa['owner'], $this->madrasa['tenant'])->put('/admin/attendance/settings', settingsForm(['unmarked' => $rule[0]]))->assertSessionHasNoErrors();
    $saved = collect($this->madrasa['tenant']->fresh()->attendance_settings['sessions'])->keyBy('key');
    expect($saved->keys()->all())->toBe(['morning', 'session_1', 'evening'])->and($saved['evening']['is_active'])->toBeFalse()->and($saved['session_1']['name'])->toBe('After Asr');
    $this->get('/admin/attendance')->assertInertia(fn (Assert $page) => $page->has('sessions', 2)->where('sessions.1.name', 'After Asr'));
});

test('sessions stand in the order of the day, wherever they were added', function () {
    $form = settingsForm(['unmarked' => AttendanceSettings::UNMARKED[0]]);
    $session = fn (?string $key, string $name, ?string $starts, ?string $ends): array => ['key' => $key, 'name' => $name, 'starts' => $starts, 'ends' => $ends, 'is_active' => true, 'class_ids' => []];
    openAs($this->madrasa['owner'], $this->madrasa['tenant'])->put('/admin/attendance/settings', [...$form, 'sessions' => [
        $session(null, 'Some time', null, null), $session('evening', '', null, null), $session('morning', '', '08:00', '12:00'), $session(null, 'After Fajr', '05:30', '07:00'),
    ]])->assertSessionHasNoErrors();
    $this->get('/admin/attendance')->assertInertia(fn (Assert $page) => $page->where('sessions', fn ($sessions): bool => collect($sessions)->pluck('name')->all() === ['After Fajr', 'Morning', 'Evening', 'Some time']));
});

test('impossible rules are refused, and only the head office changes them', function () {
    $rule = AttendanceSettings::UNMARKED[0];
    $form = settingsForm(['unmarked' => $rule]);
    $overlap = $form;
    $overlap['sessions'][1]['starts'] = '11:00';
    $none = $form;
    $none['sessions'] = array_map(fn (array $session): array => [...$session, 'is_active' => false], $none['sessions']);
    openAs($this->madrasa['owner'], $this->madrasa['tenant'])->put('/admin/attendance/settings', $overlap)->assertSessionHasErrors('sessions.1.starts');
    $this->put('/admin/attendance/settings', $none)->assertSessionHasErrors('sessions');
    $this->put('/admin/attendance/settings', [...$form, 'late_after' => 30, 'half_day_after' => 20])->assertSessionHasErrors('half_day_after');
    $this->put('/admin/attendance/settings', [...$form, 'working_days' => []])->assertSessionHasErrors('working_days');
    $foreign = attendanceMadrasa('Other Madrasa')['class']->id;
    $form['sessions'][0]['class_ids'] = [$foreign];
    openAs($this->madrasa['owner'], $this->madrasa['tenant'])->put('/admin/attendance/settings', $form)->assertSessionHasErrors('sessions.0.class_ids.0');
    openAs(member($this->madrasa['tenant'], Tenant::ROLE_BRANCH_ADMIN), $this->madrasa['tenant'])->put('/admin/attendance/settings', settingsForm(['unmarked' => $rule]))->assertForbidden();
    openAs($this->madrasa['teacher'], $this->madrasa['tenant'])->put('/admin/attendance/settings', settingsForm(['unmarked' => $rule]))->assertForbidden();
    expect($this->madrasa['tenant']->fresh()->attendance_settings)->toBeNull();
});

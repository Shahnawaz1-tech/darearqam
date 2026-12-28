<?php

use App\Models\Attendance;
use App\Models\AttendanceAlertLog;
use App\Models\LeaveRequest;
use App\Models\StudentAttendanceHistory;
use App\Models\StudentGuardian;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->madrasa = attendanceMadrasa();
    ['tenant' => $this->tenant, 'owner' => $this->owner, 'teacher' => $this->teacher] = $this->madrasa;
    [$this->ahmad, $this->bilal, $this->umar] = $this->madrasa['students'];
    $this->parent = member($this->tenant, Tenant::ROLE_PARENT);
    owned($this->tenant, StudentGuardian::class, ['student_id' => $this->ahmad->id, 'user_id' => $this->parent->id, 'name' => 'Father', 'relationship' => 'father', 'can_receive_attendance_alerts' => true, 'is_primary' => true]);
    $this->news = fn (User $user) => DB::table('notifications')->where('notifiable_id', $user->id)->orderBy('created_at')->orderBy('id')->get()->map(fn (object $row): array => json_decode($row->data, true))->where('category', 'leave')->values();
    $this->ask = fn (array $more = []) => openAs($this->parent, $this->tenant)->post("/parent/children/{$this->ahmad->id}/leave-requests", ['from_date' => '2026-03-10', 'to_date' => '2026-03-11', 'reason' => 'He has a fever', 'remarks' => 'Back on Thursday', ...$more]);
    $this->answer = fn (array $data, ?User $by = null) => openAs($by ?? $this->owner, $this->tenant)->patch(($by === null ? '/admin' : '/teacher').'/leave-requests/'.LeaveRequest::withoutGlobalScopes()->latest('id')->value('id'), $data);
    $this->handIn = fn () => openAs($this->teacher, $this->tenant)->post('/teacher/attendance/register', marks([[$this->ahmad, 'absent'], [$this->bilal, 'present'], [$this->umar, 'present']], ['submit' => true, 'class_id' => $this->madrasa['class']->id]))->assertSessionHasNoErrors();
});

test('a request reaches the office and the teacher, and the parents get a receipt', function () {
    $stranger = member($this->tenant, Tenant::ROLE_STAFF);
    ($this->ask)()->assertSessionHasNoErrors();
    expect(LeaveRequest::withoutGlobalScopes()->sole())->remarks->toBe('Back on Thursday')
        ->and(($this->news)($this->owner))->toHaveCount(1)->and(($this->news)($this->owner)[0]['message'])->toContain('Ahmad')->toContain('fever')
        ->and(($this->news)($this->teacher)[0]['action_url'])->toBe('/teacher/leave-requests')
        ->and(($this->news)($stranger))->toHaveCount(0)
        ->and(($this->news)($this->parent))->toHaveCount(1)
        ->and(AttendanceAlertLog::withoutGlobalScopes()->sole())->alert_type->toBe('leave_asked')->status->toBe('sent');
});

test('each answer is told once to the parents, and an approval also to the teacher', function () {
    ($this->ask)();
    $this->travel(1)->minutes();
    ($this->answer)(['status' => 'approved', 'note' => 'Get well soon'])->assertSessionHasNoErrors();
    ($this->answer)(['status' => 'approved', 'note' => 'Get well soon']);
    $parent = ($this->news)($this->parent);
    expect($parent)->toHaveCount(2)->and($parent->last()['message'])->toContain('approved')->toContain('Get well soon')->toContain('10 March 2026')
        ->and($parent->last()['action_url'])->toBe("/parent/children/{$this->ahmad->id}?view=attendance")
        ->and(($this->news)($this->teacher))->toHaveCount(2);
    $this->travel(1)->minutes();
    ($this->answer)(['status' => 'rejected', 'note' => null])->assertSessionHasNoErrors();
    expect(($this->news)($this->parent)->last()['message'])->toContain('refused')->and(($this->news)($this->teacher))->toHaveCount(2);
});

test('everyone reads the news in their own language, whatever the office works in', function () {
    ($this->ask)();
    $this->owner->forceFill(['locale' => 'ar'])->save();
    $this->travel(1)->minutes();
    ($this->answer)(['status' => 'approved'])->assertSessionHasNoErrors();
    expect(($this->news)($this->parent)->last()['title'])->toBe('Leave approved')->and(($this->news)($this->teacher)->last()['title'])->toBe('Student on leave');

    // What the parent chose counts more than the language of the madrasa.
    $this->tenant->forceFill(['default_locale' => 'ar'])->save();
    $this->parent->forceFill(['locale' => 'ur'])->save();
    $this->travel(1)->minutes();
    ($this->answer)(['status' => 'rejected'])->assertSessionHasNoErrors();
    expect(($this->news)($this->parent)->last())->title->toBe(__('Leave refused', [], 'ur'))->message->toContain('Ahmad')->not->toContain('refused');
});

test('the switches of the madrasa decide whether parents hear of leave', function () {
    $this->tenant->forceFill(['attendance_alert_settings' => ['enabled' => true, 'tell_leave_asked' => false, 'tell_leave_answer' => false]])->save();
    ($this->ask)();
    ($this->answer)(['status' => 'approved']);
    expect(($this->news)($this->parent))->toHaveCount(0)->and(($this->news)($this->owner))->toHaveCount(1);
});

test('a register that was handed in is not changed by an approval', function () {
    ($this->ask)();
    ($this->handIn)();
    ($this->answer)(['status' => 'approved'])->assertSessionHasNoErrors()->assertSessionHas('success');
    expect(Attendance::withoutGlobalScopes()->where('student_id', $this->ahmad->id)->sole()->status)->toBe('absent');
    openAs($this->owner, $this->tenant)->get('/admin/leave-requests?status=approved')->assertInertia(fn (Assert $page) => $page->where('leaves.data.0.handedIn', 1));

    // Only with the word of the office, and then the history says why.
    ($this->answer)(['status' => 'approved', 'correct_handed_in' => true], $this->teacher)->assertForbidden();
    ($this->answer)(['status' => 'approved', 'correct_handed_in' => true])->assertSessionHasNoErrors();
    expect(Attendance::withoutGlobalScopes()->where('student_id', $this->ahmad->id)->sole()->status)->toBe('leave')
        ->and(StudentAttendanceHistory::withoutGlobalScopes()->where('student_id', $this->ahmad->id)->latest('id')->first())->previous_status->toBe('absent')->new_status->toBe('leave')->changed_by->toBe($this->owner->id);
});

test('a madrasa can keep the answer to the office', function () {
    ($this->ask)();
    $this->tenant->forceFill(['attendance_settings' => ['leave_by_teachers' => false]])->save();
    ($this->answer)(['status' => 'approved'], $this->teacher)->assertForbidden();
    openAs($this->teacher, $this->tenant)->get('/teacher/leave-requests')->assertInertia(fn (Assert $page) => $page->where('leaves.data.0.canAnswer', false));
    ($this->answer)(['status' => 'approved'])->assertSessionHasNoErrors();
});

test('a parent asks only for the own child', function () {
    openAs($this->parent, $this->tenant)->post("/parent/children/{$this->bilal->id}/leave-requests", ['from_date' => '2026-03-10', 'to_date' => '2026-03-11', 'reason' => 'He has a fever'])->assertNotFound();
    expect(LeaveRequest::withoutGlobalScopes()->count())->toBe(0);
});

test('staff hear the answer to their own leave', function () {
    openAs($this->teacher, $this->tenant)->post('/staff/attendance/leave', ['from_date' => '2026-03-10', 'to_date' => '2026-03-10', 'reason' => 'Fever today'])->assertSessionHasNoErrors();
    ($this->answer)(['status' => 'approved'])->assertSessionHasNoErrors();
    expect(($this->news)($this->owner))->toHaveCount(1)->and(($this->news)($this->owner)[0]['action_url'])->toContain('people=staff')
        ->and(($this->news)($this->teacher)->sole()['action_url'])->toBe('/staff/attendance');
});

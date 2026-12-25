<?php

use App\Models\Attendance;
use App\Models\AttendanceSubmission;
use App\Models\Branch;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentAttendanceHistory;
use App\Models\Tenant;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->madrasa = attendanceMadrasa();
    [$this->ahmad, $this->bilal, $this->umar] = $this->madrasa['students'];
    $this->asOwner = fn () => openAs($this->madrasa['owner'], $this->madrasa['tenant']);
    $this->asTeacher = fn () => openAs($this->madrasa['teacher'], $this->madrasa['tenant']);
    $this->set = fn (array $settings) => $this->madrasa['tenant']->forceFill(['attendance_settings' => $settings])->save();
});

test('every status is saved as it was chosen, with remark and times', function (string $status) {
    ($this->asOwner)()->post('/admin/attendance', marks([[$this->ahmad, $status, ['note' => 'Seen', 'check_in' => '08:05', 'check_out' => '12:00']]]))
        ->assertSessionHasNoErrors()->assertSessionHas('success');

    expect(Attendance::withoutGlobalScopes()->sole())->status->toBe($status)->note->toBe('Seen')
        ->session->toBe('morning')->marked_by->toBe($this->madrasa['owner']->id)
        ->and($this->get('/admin/attendance?date=2026-03-10&session=morning&class_id='.$this->madrasa['class']->id)->assertOk())
        ->assertInertia(fn (Assert $page) => $page->has('students', 3)->where('students.0.status', $status)->where('students.1.status', null));
})->with(['present', 'absent', 'late', 'half_day', 'leave', 'excused']);

test('sessions of one day are separate, and saving twice keeps one record and its history', function () {
    ($this->asOwner)()->post('/admin/attendance', marks([[$this->ahmad, 'present']]))->assertSessionHasNoErrors();
    $this->post('/admin/attendance', marks([[$this->ahmad, 'absent']], ['session' => 'evening']))->assertSessionHasNoErrors();
    $this->post('/admin/attendance', marks([[$this->ahmad, 'late']]))->assertSessionHasNoErrors();
    $this->post('/admin/attendance', marks([[$this->ahmad, 'late']]))->assertSessionHasNoErrors();

    expect(Attendance::withoutGlobalScopes()->orderBy('session')->pluck('status', 'session')->all())->toBe(['evening' => 'absent', 'morning' => 'late'])
        // Saving the same again is not a change.
        ->and(StudentAttendanceHistory::withoutGlobalScopes()->where('session', 'morning')->orderBy('id')->get(['previous_status', 'new_status'])->toArray())
        ->toBe([['previous_status' => null, 'new_status' => 'present'], ['previous_status' => 'present', 'new_status' => 'late']]);
});

test('many are marked at once, one student twice is refused, and nobody becomes absent alone', function () {
    ($this->asOwner)()->post('/admin/attendance', marks([[$this->ahmad, 'present'], [$this->ahmad, 'absent']]))->assertSessionHasErrors('attendance.0.student_id');
    $this->post('/admin/attendance', marks([[$this->ahmad, 'present'], [$this->bilal, 'present'], [$this->umar, null]]))->assertSessionHasNoErrors();

    expect(Attendance::withoutGlobalScopes()->pluck('student_id')->all())->toBe([$this->ahmad->id, $this->bilal->id]);
});

test('a day that has not come yet and an unknown session are refused', function () {
    ($this->asOwner)()->post('/admin/attendance', marks([[$this->ahmad, 'present']], ['date' => '2026-03-11']))->assertSessionHasErrors('date');
    $this->post('/admin/attendance', marks([[$this->ahmad, 'present']], ['session' => 'midnight']))->assertSessionHasErrors('session');
    $this->post('/admin/attendance', marks([[$this->ahmad, 'present', ['check_in' => '10:00', 'check_out' => '09:00']]]))->assertSessionHasErrors('attendance.0.check_out');

    expect(Attendance::withoutGlobalScopes()->count())->toBe(0);
});

test('the day follows the clock of the madrasa, not of the server', function () {
    // 01:30 on the 11th in Karachi is still the 10th in UTC.
    $this->travelTo('2026-03-10 20:30:00');
    ($this->asOwner)()->get('/admin/attendance')->assertInertia(fn (Assert $page) => $page->where('today', '2026-03-11')->where('date', '2026-03-11'));
    $this->post('/admin/attendance', marks([[$this->ahmad, 'present']], ['date' => '2026-03-11']))->assertSessionHasNoErrors();

    expect(Attendance::withoutGlobalScopes()->sole()->date->toDateString())->toBe('2026-03-11');
});

test('a teacher marks the own class only, whatever the browser sends', function () {
    $stranger = $this->madrasa['stranger'];
    ($this->asTeacher)()->get('/teacher/attendance')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('admin/attendance')->has('choices.classes', 1)->has('staff', 0));
    $this->get('/teacher/attendance?class_id='.$this->madrasa['other']->id)->assertInertia(fn (Assert $page) => $page
        ->where('filters.class_id', '')->where('students', fn ($students) => collect($students)->doesntContain('id', $stranger->id)));
    $this->post('/teacher/attendance/register', marks([[$this->ahmad, 'present']]))->assertSessionHasNoErrors();
    $this->post('/teacher/attendance/register', marks([[$stranger, 'present']]))->assertNotFound();
    // One foreign student spoils the whole register; nothing is saved by halves.
    $this->post('/teacher/attendance/register', marks([[$this->bilal, 'present'], [$stranger, 'present']]))->assertNotFound();
    $this->get("/teacher/attendance/students/{$stranger->id}/history")->assertForbidden();
    $this->post('/admin/attendance', marks([[$this->ahmad, 'present']]))->assertForbidden();

    expect(Attendance::withoutGlobalScopes()->pluck('student_id')->all())->toBe([$this->ahmad->id]);
});

test('nobody marks students of another branch or madrasa', function () {
    $tenant = $this->madrasa['tenant'];
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);
    $class = owned($tenant, MadrasaClass::class, ['name' => 'Branch class', 'type' => 'general', 'session' => '2026', 'is_active' => true, 'branch_id' => $branch->id]);
    $here = owned($tenant, Student::class, ['name' => 'Here', 'class_id' => $class->id, 'status' => 'active', 'branch_id' => $branch->id]);
    $admin = member($tenant, Tenant::ROLE_BRANCH_ADMIN, $branch);
    openAs($admin, $tenant)->post('/admin/attendance', marks([[$here, 'present']]))->assertSessionHasNoErrors();
    $this->post('/admin/attendance', marks([[$here, 'late'], [$this->ahmad, 'present']]))->assertNotFound();

    $foreign = attendanceMadrasa('Other Madrasa')['students'][0];
    openAs($this->madrasa['owner'], $tenant)->post('/admin/attendance', marks([[$foreign, 'present']]))->assertSessionHasErrors('attendance.0.student_id');

    expect(Attendance::withoutGlobalScopes()->get())->toHaveCount(1)->first()->status->toBe('present');
});

test('a register is handed in once and keeps who did it', function () {
    ($this->asTeacher)()->post('/teacher/attendance/register', marks([[$this->ahmad, 'present']], ['submit' => true, 'class_id' => $this->madrasa['class']->id]))->assertSessionHasNoErrors();
    // The usual rule: who was not marked stays not marked.
    expect(AttendanceSubmission::withoutGlobalScopes()->sole())->students->toBe(3)->marked->toBe(1)->submitted_by->toBe($this->madrasa['teacher']->id)
        ->and(Attendance::withoutGlobalScopes()->count())->toBe(1);

    ($this->asOwner)()->post('/admin/attendance', marks([[$this->bilal, 'absent']], ['submit' => true, 'class_id' => $this->madrasa['class']->id]))->assertSessionHasNoErrors();
    expect(AttendanceSubmission::withoutGlobalScopes()->sole())->marked->toBe(2)->submitted_by->toBe($this->madrasa['teacher']->id);
    $this->get('/admin/attendance?date=2026-03-10&session=morning')->assertInertia(fn (Assert $page) => $page
        ->where('board.0.class', 'Sania')->where('board.0.state', 'none')->where('board.1.class', 'Ula')->where('board.1.state', 'submitted'));
    ($this->asTeacher)()->post('/teacher/attendance/register', marks([], ['submit' => true, 'class_id' => $this->madrasa['other']->id]))->assertNotFound();
});

test('a madrasa can ask for a full register, or let the rest become absent after a confirmation', function () {
    $submit = ['submit' => true, 'class_id' => $this->madrasa['class']->id];
    ($this->set)(['unmarked' => 'block']);
    ($this->asTeacher)()->post('/teacher/attendance/register', marks([[$this->ahmad, 'present']], $submit))->assertSessionHasErrors('submit');
    // Refused as a whole: the marks did not slip through.
    expect(Attendance::withoutGlobalScopes()->count())->toBe(0);

    ($this->set)(['unmarked' => 'absent']);
    $this->post('/teacher/attendance/register', marks([[$this->ahmad, 'present']], $submit))->assertSessionHasErrors('submit');
    expect(Attendance::withoutGlobalScopes()->count())->toBe(0);
    $this->post('/teacher/attendance/register', marks([[$this->ahmad, 'present']], [...$submit, 'confirm_unmarked' => true]))->assertSessionHasNoErrors();
    expect(Attendance::withoutGlobalScopes()->orderBy('student_id')->pluck('status')->all())->toBe(['present', 'absent', 'absent'])
        ->and(StudentAttendanceHistory::withoutGlobalScopes()->where('source', 'submission')->count())->toBe(2);
});

test('a locked register is closed for the teacher and open for the office', function () {
    ($this->set)(['lock_after_submit' => true]);
    ($this->asTeacher)()->post('/teacher/attendance/register', marks([[$this->ahmad, 'present']], ['submit' => true, 'class_id' => $this->madrasa['class']->id]))->assertSessionHasNoErrors();
    $this->post('/teacher/attendance/register', marks([[$this->ahmad, 'absent']]))->assertUnprocessable();
    // The older form on the teacher dashboard follows the same rule.
    $this->post('/teacher/attendance', ['class_id' => $this->madrasa['class']->id, 'date' => '2026-03-10', 'session' => 'morning', 'entries' => [['student_id' => $this->ahmad->id, 'status' => 'absent']]])->assertSessionHasErrors('date');
    expect(Attendance::withoutGlobalScopes()->sole()->status)->toBe('present');

    ($this->asOwner)()->post('/admin/attendance', marks([[$this->ahmad, 'absent']]))->assertSessionHasNoErrors();
    expect(Attendance::withoutGlobalScopes()->sole()->status)->toBe('absent');
});

test('old days close for teachers, days off can be closed, and a reason can be asked for', function () {
    ($this->set)(['teacher_edit_days' => 2, 'reason_required' => true]);
    ($this->asTeacher)()->post('/teacher/attendance/register', marks([[$this->ahmad, 'present']], ['date' => '2026-03-07']))->assertSessionHasErrors('date');
    $this->post('/teacher/attendance/register', marks([[$this->ahmad, 'present']], ['date' => '2026-03-08']))->assertSessionHasNoErrors();
    $this->post('/teacher/attendance/register', marks([[$this->ahmad, 'late']], ['date' => '2026-03-08']))->assertSessionHasErrors('reason');
    $this->post('/teacher/attendance/register', marks([[$this->ahmad, 'late']], ['date' => '2026-03-08', 'reason' => 'Came at nine']))->assertSessionHasNoErrors();
    expect(StudentAttendanceHistory::withoutGlobalScopes()->latest('id')->first()->reason)->toBe('Came at nine');

    // A Tuesday that this madrasa does not work on.
    ($this->set)(['block_off_days' => true, 'working_days' => [0, 1, 3, 4, 6]]);
    ($this->asOwner)()->post('/admin/attendance', marks([[$this->ahmad, 'present']]))->assertSessionHasErrors('date');
});

test('a madrasa names its own sessions and gives them to some classes only', function () {
    ($this->set)(['sessions' => [daySession('morning'), daySession('session_1', '16:00', '18:00', [$this->madrasa['class']->id], 'After Asr')]]);
    ($this->asOwner)()->post('/admin/attendance', marks([[$this->ahmad, 'present']], ['session' => 'session_1']))->assertSessionHasNoErrors();
    $this->get('/admin/attendance?date=2026-03-10&session=session_1')->assertInertia(fn (Assert $page) => $page
        ->where('sessions.1.name', 'After Asr')->has('board', 1)->where('board.0.class', 'Ula'));
    // It is no session of the day any more.
    $this->post('/admin/attendance', marks([[$this->ahmad, 'present']], ['session' => 'evening']))->assertSessionHasErrors('session');
});

test('the page shows how far every session of the day is, for all classes and for one', function () {
    $this->madrasa['tenant']->forceFill(['attendance_settings' => ['sessions' => [
        daySession('morning', '08:00', '12:00'), daySession('session_1', '13:00', '15:00', [$this->madrasa['class']->id], 'After Zuhr'), daySession('evening', '16:00', '18:00'),
    ]]])->save();
    ($this->asOwner)()->post('/admin/attendance', marks([[$this->ahmad, 'present'], [$this->bilal, 'late'], [$this->umar, 'absent']]))->assertSessionHasNoErrors();
    $this->post('/admin/attendance', marks([[$this->ahmad, 'leave']], ['session' => 'session_1']))->assertSessionHasNoErrors();

    $this->get('/admin/attendance?date=2026-03-10&session=morning')->assertInertia(fn (Assert $page) => $page
        ->where('running', 'morning')->where('canSetUp', true)->has('day', 3)
        ->where('day.0', ['key' => 'morning', 'counts' => ['absent' => 1, 'late' => 1, 'present' => 1], 'percentage' => 66.7, 'places' => 2, 'open' => 1, 'students' => 4, 'marked' => 3])
        // Only one class has the second session.
        ->where('day.1.key', 'session_1')->where('day.1.places', 1)->where('day.1.students', 3)->where('day.1.marked', 1)
        ->where('board.1.class', 'Ula')->where('board.1.state', 'marked')->where('board.1.counts.late', 1)
        ->where('board.1.sessions', [['key' => 'morning', 'state' => 'marked'], ['key' => 'session_1', 'state' => 'partial'], ['key' => 'evening', 'state' => 'none']])
        ->has('board.0.sessions', 2));
    $this->get('/admin/attendance?date=2026-03-10&session=session_1&class_id='.$this->madrasa['class']->id)->assertInertia(fn (Assert $page) => $page
        ->has('board', 0)->has('day', 3)->where('day.1.marked', 1)->where('day.1.counts', ['leave' => 1]));
    ($this->asTeacher)()->get('/teacher/attendance?date=2026-03-10&session=morning')->assertInertia(fn (Assert $page) => $page
        ->where('canSetUp', false)->has('board', 1)->where('day.0.students', 3));
});

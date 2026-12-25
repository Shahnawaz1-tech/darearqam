<?php

use App\Models\Attendance;
use App\Models\AttendanceCorrection;
use App\Models\Branch;
use App\Models\LeaveRequest;
use App\Models\StaffAttendance;
use App\Models\StaffAttendanceHistory;
use App\Models\Student;
use App\Models\StudentAttendanceHistory;
use App\Models\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->madrasa = attendanceMadrasa();
    [$this->ahmad, $this->bilal] = $this->madrasa['students'];
    $this->asOwner = fn () => openAs($this->madrasa['owner'], $this->madrasa['tenant']);
    $this->asTeacher = fn () => openAs($this->madrasa['teacher'], $this->madrasa['tenant']);
    $this->leave = fn (array $more): LeaveRequest => owned($this->madrasa['tenant'], LeaveRequest::class, ['from_date' => '2026-03-10', 'to_date' => '2026-03-11', 'reason' => 'Unwell', 'status' => 'pending', ...$more]);
    $this->mark = fn (Student $student, string $status, string $date = '2026-03-10') => ($this->asOwner)()->post('/admin/attendance', marks([[$student, $status]], ['date' => $date]))->assertSessionHasNoErrors();
    $this->ask = fn (array $more = []): array => ['student_id' => $this->ahmad->id, 'date' => '2026-03-10', 'session' => 'morning', 'requested_status' => 'late', 'reason' => 'He came at nine', ...$more];
});

test('approved leave turns an ordinary absence into leave, and pending leave does not', function () {
    ($this->leave)(['student_id' => $this->ahmad->id, 'status' => 'approved']);
    ($this->leave)(['student_id' => $this->bilal->id]);
    ($this->asOwner)()->get('/admin/attendance?date=2026-03-10&session=morning&class_id='.$this->madrasa['class']->id)
        ->assertInertia(fn (Assert $page) => $page->where('students.0.on_leave', true)->where('students.1.on_leave', false));
    $this->post('/admin/attendance', marks([[$this->ahmad, 'absent'], [$this->bilal, 'absent']]))->assertSessionHasNoErrors();

    expect(Attendance::withoutGlobalScopes()->orderBy('student_id')->pluck('status')->all())->toBe(['leave', 'absent']);
});

test('approving leave later corrects the absence and keeps what was there before', function () {
    ($this->mark)($this->ahmad, 'absent');
    ($this->mark)($this->bilal, 'present');
    $leave = ($this->leave)(['student_id' => $this->ahmad->id]);
    $here = ($this->leave)(['student_id' => $this->bilal->id]);
    ($this->asTeacher)()->patch("/teacher/leave-requests/{$leave->id}", ['status' => 'approved'])->assertSessionHasNoErrors();
    $this->patch("/teacher/leave-requests/{$here->id}", ['status' => 'approved'])->assertSessionHasNoErrors();

    expect(Attendance::withoutGlobalScopes()->orderBy('student_id')->pluck('status')->all())->toBe(['leave', 'present'])
        ->and(StudentAttendanceHistory::withoutGlobalScopes()->where('source', 'leave')->sole())->previous_status->toBe('absent')->new_status->toBe('leave');
});

test('a refused leave changes nothing', function () {
    ($this->mark)($this->ahmad, 'absent');
    $leave = ($this->leave)(['student_id' => $this->ahmad->id]);
    ($this->asOwner)()->patch("/admin/leave-requests/{$leave->id}", ['status' => 'rejected', 'note' => 'No'])->assertSessionHasNoErrors();

    expect(Attendance::withoutGlobalScopes()->sole()->status)->toBe('absent');
});

test('staff ask for their own leave; the office answers, colleagues and the person do not', function () {
    Storage::fake('local');
    Storage::fake('private');
    ($this->asTeacher)()->post('/staff/attendance/leave', ['from_date' => '2026-03-10', 'to_date' => '2026-03-12', 'reason' => 'Fever', 'document' => UploadedFile::fake()->create('note.pdf', 20, 'application/pdf')])->assertSessionHasNoErrors();
    $leave = LeaveRequest::withoutGlobalScopes()->sole();
    expect($leave)->user_id->toBe($this->madrasa['teacher']->id)->student_id->toBeNull()->status->toBe('pending');
    $this->get("/leave-requests/{$leave->id}/document")->assertOk();
    $this->patch("/teacher/leave-requests/{$leave->id}", ['status' => 'approved'])->assertForbidden();
    openAs(member($this->madrasa['tenant'], Tenant::ROLE_STAFF), $this->madrasa['tenant'])->get("/leave-requests/{$leave->id}/document")->assertForbidden();

    ($this->asOwner)()->patch("/admin/leave-requests/{$leave->id}", ['status' => 'approved'])->assertSessionHasNoErrors();
    $this->post('/admin/attendance/staff', ['date' => '2026-03-10', 'session' => 'morning', 'attendance' => [['user_id' => $this->madrasa['teacher']->id, 'status' => 'absent']]])->assertSessionHasNoErrors();
    expect(StaffAttendance::withoutGlobalScopes()->sole()->status)->toBe('leave');
    // Answered leave stays.
    ($this->asTeacher)()->delete("/staff/attendance/leave/{$leave->id}");
    expect($leave->fresh()->status)->toBe('approved');
});

test('staff attendance has its own statuses, times and history', function () {
    $entry = fn (string $status) => ['date' => '2026-03-10', 'session' => 'morning', 'attendance' => [['user_id' => $this->madrasa['teacher']->id, 'status' => $status, 'check_in' => '08:00', 'check_out' => '13:00']]];
    ($this->asOwner)()->post('/admin/attendance/staff', $entry('present'))->assertSessionHasNoErrors();
    $this->post('/admin/attendance/staff', $entry('half_day'))->assertSessionHasNoErrors();
    expect(StaffAttendance::withoutGlobalScopes()->sole())->status->toBe('half_day')
        ->and(StaffAttendanceHistory::withoutGlobalScopes()->orderBy('id')->pluck('new_status')->all())->toBe(['present', 'half_day'])
        ->and(Attendance::withoutGlobalScopes()->count())->toBe(0);

    ($this->asTeacher)()->post('/admin/attendance/staff', $entry('present'))->assertForbidden();
    $this->get('/staff/attendance')->assertOk()->assertInertia(fn (Assert $page) => $page->component('staff/attendance')->has('records', 1)->where('records.0.status', 'half_day'));
    openAs(member($this->madrasa['tenant'], Tenant::ROLE_STAFF), $this->madrasa['tenant'])->get('/staff/attendance')->assertInertia(fn (Assert $page) => $page->has('records', 0));
});

test('a teacher asks for a correction and only the office can make it so', function () {
    ($this->mark)($this->ahmad, 'absent');
    ($this->asTeacher)()->post('/teacher/attendance/corrections', ($this->ask)())->assertSessionHasNoErrors();
    $correction = AttendanceCorrection::withoutGlobalScopes()->sole();
    expect($correction)->current_status->toBe('absent')->requested_status->toBe('late')->status->toBe('pending')->requested_by->toBe($this->madrasa['teacher']->id)
        ->and(Attendance::withoutGlobalScopes()->sole()->status)->toBe('absent');
    // The same is not asked twice, and nobody answers the own request.
    $this->post('/teacher/attendance/corrections', ($this->ask)());
    expect(AttendanceCorrection::withoutGlobalScopes()->count())->toBe(1);
    $this->patch("/admin/attendance/corrections/{$correction->id}", ['approve' => true])->assertForbidden();

    ($this->asOwner)()->patch("/admin/attendance/corrections/{$correction->id}", ['approve' => true, 'note' => 'Seen on the list'])->assertSessionHasNoErrors();
    expect(Attendance::withoutGlobalScopes()->sole()->status)->toBe('late')
        ->and($correction->fresh())->status->toBe('approved')->decided_by->toBe($this->madrasa['owner']->id)->decided_at->not->toBeNull()
        ->and(StudentAttendanceHistory::withoutGlobalScopes()->where('source', 'correction')->sole())->previous_status->toBe('absent')->new_status->toBe('late')->reason->toContain('He came at nine');
    // It is answered once.
    $this->patch("/admin/attendance/corrections/{$correction->id}", ['approve' => false]);
    expect($correction->fresh()->status)->toBe('approved');
});

test('a refused correction leaves the attendance alone', function () {
    ($this->mark)($this->ahmad, 'absent');
    ($this->asTeacher)()->post('/teacher/attendance/corrections', ($this->ask)());
    $correction = AttendanceCorrection::withoutGlobalScopes()->sole();
    ($this->asOwner)()->patch("/admin/attendance/corrections/{$correction->id}", ['approve' => false, 'note' => 'He was not here'])->assertSessionHasNoErrors();

    expect(Attendance::withoutGlobalScopes()->sole()->status)->toBe('absent')->and($correction->fresh())->status->toBe('rejected')->decision_note->toBe('He was not here');
});

test('corrections stay inside the own class, branch and madrasa', function () {
    ($this->asTeacher)()->post('/teacher/attendance/corrections', ($this->ask)(['student_id' => $this->madrasa['stranger']->id]))->assertNotFound();
    $this->post('/teacher/attendance/corrections', ($this->ask)(['student_id' => null, 'user_id' => $this->madrasa['owner']->id]))->assertForbidden();
    $this->post('/teacher/attendance/corrections', ($this->ask)(['reason' => 'x']))->assertSessionHasErrors('reason');
    ($this->asOwner)()->post('/admin/attendance/corrections', ($this->ask)())->assertSessionHasNoErrors();
    $correction = AttendanceCorrection::withoutGlobalScopes()->sole();

    $branch = Branch::factory()->create(['tenant_id' => $this->madrasa['tenant']->id]);
    openAs(member($this->madrasa['tenant'], Tenant::ROLE_BRANCH_ADMIN, $branch), $this->madrasa['tenant'])
        ->patch("/admin/attendance/corrections/{$correction->id}", ['approve' => true])->assertForbidden();
    $this->get('/admin/attendance/corrections')->assertInertia(fn (Assert $page) => $page->has('corrections.data', 0));
    $foreign = attendanceMadrasa('Other Madrasa');
    openAs($foreign['owner'], $foreign['tenant'])->patch("/admin/attendance/corrections/{$correction->id}", ['approve' => true])->assertNotFound();
    expect($correction->fresh()->status)->toBe('pending');
});

test('the madrasa can keep corrections to the office', function () {
    $this->madrasa['tenant']->forceFill(['attendance_settings' => ['teacher_corrections' => false]])->save();
    ($this->asTeacher)()->post('/teacher/attendance/corrections', ($this->ask)())->assertForbidden();
});

test('removing a record keeps its history', function () {
    ($this->mark)($this->ahmad, 'absent');
    ($this->asOwner)()->delete('/admin/attendance/'.Attendance::withoutGlobalScopes()->sole()->id)->assertSessionHasNoErrors();

    expect(Attendance::withoutGlobalScopes()->count())->toBe(0)
        ->and(StudentAttendanceHistory::withoutGlobalScopes()->latest('id')->first())->previous_status->toBe('absent')->new_status->toBe('removed');
});

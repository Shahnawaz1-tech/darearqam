<?php

use App\Models\Attendance;
use App\Models\Branch;
use App\Models\LeaveRequest;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-23 12:00', 'Asia/Karachi'));
    $this->madrasa = Tenant::create(['name' => 'Leave Madrasa']);
    $this->owner = member($this->madrasa, Tenant::ROLE_OWNER);
    $this->teacher = member($this->madrasa, Tenant::ROLE_STAFF);
    $this->parent = member($this->madrasa, Tenant::ROLE_PARENT);
    $this->studentUser = member($this->madrasa, Tenant::ROLE_STUDENT);
    $class = fn (string $name): MadrasaClass => owned($this->madrasa, MadrasaClass::class, ['name' => $name, 'type' => 'dars_e_nizami', 'session' => '1448', 'is_active' => true]);
    [$this->class, $this->otherClass] = [$class('Ula'), $class('Sania')];
    DB::table('teacher_class')->insert(['tenant_id' => $this->madrasa->id, 'user_id' => $this->teacher->id, 'class_id' => $this->class->id]);
    $this->student = owned($this->madrasa, Student::class, ['name' => 'Bilal', 'status' => 'active', 'class_id' => $this->class->id, 'user_id' => $this->studentUser->id]);
    $this->stranger = owned($this->madrasa, Student::class, ['name' => 'Hamza', 'status' => 'active', 'class_id' => $this->otherClass->id]);
    owned($this->madrasa, StudentGuardian::class, ['student_id' => $this->student->id, 'user_id' => $this->parent->id, 'name' => 'Father', 'relationship' => 'father']);
    $this->ask = ['from_date' => '2026-12-24', 'to_date' => '2026-12-26', 'reason' => 'A wedding at home'];
    $this->leave = fn (Student $student, array $more = []): LeaveRequest => owned($student->tenant_id === $this->madrasa->id ? $this->madrasa : Tenant::find($student->tenant_id), LeaveRequest::class, [
        'student_id' => $student->id, 'from_date' => '2026-12-24', 'to_date' => '2026-12-26', 'reason' => 'Unwell', ...$more,
    ]);
});

test('a student asks for leave, the teacher answers with a note, and the student reads it', function () {
    openAs($this->studentUser, $this->madrasa)->post('/student/leave-requests', $this->ask)->assertSessionHasNoErrors()->assertSessionHas('success');
    $leave = LeaveRequest::withoutGlobalScopes()->sole();
    expect($leave)->status->toBe('pending')->requested_by->toBe($this->studentUser->id);

    openAs($this->teacher, $this->madrasa)->get('/teacher/leave-requests')->assertInertia(fn (Assert $page) => $page
        ->component('leave/index')->has('leaves.data', 1)
        ->where('leaves.data.0.student', 'Bilal')->where('leaves.data.0.className', 'Ula')->where('leaves.data.0.days', 3)
        ->where('leaves.data.0.fromDate', '2026-12-24'));
    $this->patch("/teacher/leave-requests/{$leave->id}", ['status' => 'approved', 'note' => 'Come back on Sunday'])->assertSessionHasNoErrors();
    expect($leave->fresh())->status->toBe('approved')->decided_by->toBe($this->teacher->id)
        ->decided_at->not->toBeNull()
        // An approval is only an answer: it never writes attendance.
        ->and(Attendance::withoutGlobalScopes()->count())->toBe(0);

    openAs($this->studentUser, $this->madrasa)->get('/student/leave-requests')->assertInertia(fn (Assert $page) => $page
        ->component('student/section')->where('section', 'leave')
        ->where('leave.0.status', 'approved')->where('leave.0.note', 'Come back on Sunday'));
});

test('a parent asks and takes back leave only for their own child', function () {
    openAs($this->parent, $this->madrasa)->post("/parent/children/{$this->student->id}/leave-requests", $this->ask)->assertSessionHasNoErrors();
    $leave = LeaveRequest::withoutGlobalScopes()->sole();
    expect($leave->requested_by)->toBe($this->parent->id);
    $this->get("/parent/children/{$this->student->id}")->assertInertia(fn (Assert $page) => $page->where('leave.0.reason', 'A wedding at home'));

    $foreign = ($this->leave)($this->stranger);
    $this->post("/parent/children/{$this->stranger->id}/leave-requests", $this->ask)->assertNotFound();
    $this->delete("/parent/children/{$this->stranger->id}/leave-requests/{$foreign->id}")->assertNotFound();
    // Another child's request cannot be reached through my own child.
    $this->delete("/parent/children/{$this->student->id}/leave-requests/{$foreign->id}")->assertNotFound();

    $this->delete("/parent/children/{$this->student->id}/leave-requests/{$leave->id}")->assertSessionHas('success');
    expect(LeaveRequest::withoutGlobalScopes()->pluck('id')->all())->toBe([$foreign->id]);
});

test('the same days are asked for once', function () {
    $refused = ($this->leave)($this->student, ['status' => 'rejected']);
    $url = '/student/leave-requests';

    openAs($this->studentUser, $this->madrasa)->post($url, $this->ask)->assertSessionHasNoErrors();
    $this->post($url, $this->ask)->assertSessionHasErrors('from_date');
    $this->post($url, [...$this->ask, 'from_date' => '2026-12-26', 'to_date' => '2026-12-30'])->assertSessionHasErrors('from_date');
    $this->post($url, [...$this->ask, 'from_date' => '2026-12-27', 'to_date' => '2026-12-27'])->assertSessionHasNoErrors();
    $this->post($url, [...$this->ask, 'from_date' => '2026-12-20', 'to_date' => '2026-12-21'])->assertSessionHasErrors('from_date');
    $this->post($url, [...$this->ask, 'from_date' => '2027-01-05', 'to_date' => '2027-01-02'])->assertSessionHasErrors('to_date');
    expect(LeaveRequest::withoutGlobalScopes()->where('id', '!=', $refused->id)->count())->toBe(2);
});

test('an answered leave cannot be taken back, and nobody takes back another student\'s', function () {
    $answered = ($this->leave)($this->student, ['status' => 'approved']);
    $other = ($this->leave)($this->stranger);

    openAs($this->studentUser, $this->madrasa)->delete("/student/leave-requests/{$answered->id}")->assertSessionHasErrors('message');
    $this->delete("/student/leave-requests/{$other->id}")->assertNotFound();
    expect(LeaveRequest::withoutGlobalScopes()->count())->toBe(2);
});

test('a teacher answers only for students of their classes', function () {
    $leave = ($this->leave)($this->stranger);
    $mine = ($this->leave)($this->student);

    openAs($this->teacher, $this->madrasa)->get('/teacher/leave-requests')->assertInertia(fn (Assert $page) => $page
        ->has('leaves.data', 1)->where('leaves.data.0.id', $mine->id)->has('classes', 1));
    $this->patch("/teacher/leave-requests/{$leave->id}", ['status' => 'approved'])->assertForbidden();
    $this->patch("/teacher/leave-requests/{$mine->id}", ['status' => 'pending'])->assertSessionHasErrors('status');
    $this->get('/admin/leave-requests')->assertForbidden();

    foreach ([Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT, Tenant::ROLE_ACCOUNTANT, Tenant::ROLE_COMPUTER_OPERATOR] as $role) {
        openAs(member($this->madrasa, $role), $this->madrasa)->patch("/teacher/leave-requests/{$mine->id}", ['status' => 'approved'])->assertForbidden();
        $this->patch("/admin/leave-requests/{$mine->id}", ['status' => 'approved'])->assertForbidden();
    }
    expect(LeaveRequest::withoutGlobalScopes()->where('status', '!=', 'pending')->count())->toBe(0);
});

test('leave of another madrasa or branch cannot be reached', function () {
    $other = Tenant::create(['name' => 'Other Madrasa']);
    $foreign = ($this->leave)(owned($other, Student::class, ['name' => 'Secret', 'status' => 'active']));
    $mine = ($this->leave)($this->student);

    openAs($this->owner, $this->madrasa)->get('/admin/leave-requests')->assertInertia(fn (Assert $page) => $page->has('leaves.data', 1));
    $this->patch("/admin/leave-requests/{$foreign->id}", ['status' => 'approved'])->assertNotFound();

    $city = Branch::query()->create(['tenant_id' => $this->madrasa->id, 'name' => 'City']);
    openAs(member($this->madrasa, Tenant::ROLE_BRANCH_ADMIN, $city), $this->madrasa)
        ->get('/admin/leave-requests')->assertInertia(fn (Assert $page) => $page->has('leaves.data', 0));
    $this->patch("/admin/leave-requests/{$mine->id}", ['status' => 'approved'])->assertForbidden();
});

test('staff filter by status, class and name', function () {
    ($this->leave)($this->student);
    ($this->leave)($this->stranger, ['status' => 'approved']);

    $count = fn (string $query, int $expected) => openAs($this->owner, $this->madrasa)->get('/admin/leave-requests'.$query)
        ->assertInertia(fn (Assert $page) => $page->has('leaves.data', $expected));

    $count('', 1);
    $count('?status=all', 2);
    $count('?status=approved', 1);
    $count('?status=all&search=Ham', 1);
    $count("?status=all&class_id={$this->class->id}", 1);
});

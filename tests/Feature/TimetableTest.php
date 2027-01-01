<?php

use App\Models\AcademicSession;
use App\Models\Attendance;
use App\Models\Branch;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\StudentSection;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\TimetableSlot;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->madrasa = Tenant::create(['name' => 'Timetable Madrasa']);
    $this->owner = member($this->madrasa, Tenant::ROLE_OWNER);
    $this->teacher = member($this->madrasa, Tenant::ROLE_STAFF);
    $this->class = owned($this->madrasa, MadrasaClass::class, ['name' => 'Ula', 'type' => 'dars_e_nizami', 'session' => '1448', 'is_active' => true]);
    $this->subject = owned($this->madrasa, Subject::class, ['name' => 'Nahw', 'class_id' => $this->class->id, 'is_active' => true]);
    $this->period = [
        'class_id' => $this->class->id,
        'subject_id' => $this->subject->id,
        'teacher_id' => $this->teacher->id,
        'weekdays' => [6, 0],
        'starts_at' => '08:00',
        'ends_at' => '08:40',
        'room' => 'Room 1',
    ];
});

test('the owner sets, changes and removes periods', function () {
    openAs($this->owner, $this->madrasa)->post('/admin/timetable', $this->period)->assertSessionHasNoErrors();

    expect(TimetableSlot::withoutGlobalScopes()->pluck('weekday')->sort()->values()->all())->toBe([0, 6]);
    $slot = TimetableSlot::withoutGlobalScopes()->where('weekday', 0)->firstOrFail();

    $this->patch("/admin/timetable/{$slot->id}", [...$this->period, 'weekday' => 1, 'ends_at' => '09:00'])->assertSessionHasNoErrors();
    $this->get('/admin/timetable?class_id='.$this->class->id)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('timetable/index')
        ->where('canManage', true)
        ->where('canSetUp', true)
        ->has('slots', 2)
        ->where('slots.0.weekday', 1)
        ->where('slots.0.subject', 'Nahw')
        ->where('slots.0.endsAt', '09:00'));

    $this->delete("/admin/timetable/{$slot->id}")->assertSessionHas('success');
    expect(TimetableSlot::withoutGlobalScopes()->count())->toBe(1);
});

test('a class or a teacher cannot be in two places at once', function () {
    $second = owned($this->madrasa, MadrasaClass::class, ['name' => 'Sania', 'type' => 'dars_e_nizami', 'session' => '1448', 'is_active' => true]);
    $sarf = owned($this->madrasa, Subject::class, ['name' => 'Sarf', 'class_id' => $second->id, 'is_active' => true]);
    openAs($this->owner, $this->madrasa)->post('/admin/timetable', $this->period)->assertSessionHasNoErrors();

    $overlap = [...$this->period, 'starts_at' => '08:30', 'ends_at' => '09:10', 'weekdays' => [2, 0]];
    $this->post('/admin/timetable', [...$overlap, 'teacher_id' => null])->assertSessionHasErrors('starts_at');
    $this->post('/admin/timetable', [...$overlap, 'class_id' => $second->id, 'subject_id' => $sarf->id])->assertSessionHasErrors('teacher_id');
    // Nothing is saved when one of the chosen days clashes.
    expect(TimetableSlot::withoutGlobalScopes()->count())->toBe(2);

    // The next period may start the minute the last one ends.
    $this->post('/admin/timetable', [...$overlap, 'starts_at' => '08:40', 'weekdays' => [0]])->assertSessionHasNoErrors();
    // Saving a period without moving it does not clash with itself.
    $slot = TimetableSlot::withoutGlobalScopes()->firstOrFail();
    $this->patch("/admin/timetable/{$slot->id}", [...$this->period, 'weekday' => $slot->weekday])->assertSessionHasNoErrors();
});

test('sections may run side by side, but not against a period of the whole class', function () {
    [$a, $b] = [
        owned($this->madrasa, StudentSection::class, ['name' => 'A', 'class_id' => $this->class->id, 'is_active' => true]),
        owned($this->madrasa, StudentSection::class, ['name' => 'B', 'class_id' => $this->class->id, 'is_active' => true]),
    ];
    $day = [...$this->period, 'weekdays' => [1], 'teacher_id' => null];

    openAs($this->owner, $this->madrasa)->post('/admin/timetable', [...$day, 'section_id' => $a->id])->assertSessionHasNoErrors();
    $this->post('/admin/timetable', [...$day, 'section_id' => $b->id])->assertSessionHasNoErrors();
    $this->post('/admin/timetable', [...$day, 'section_id' => $b->id])->assertSessionHasErrors('starts_at');
    $this->post('/admin/timetable', $day)->assertSessionHasErrors('starts_at');
});

test('wrong times, days and links are refused', function (array $change, string $field) {
    openAs($this->owner, $this->madrasa)->post('/admin/timetable', [...$this->period, ...$change])->assertSessionHasErrors($field);
    expect(TimetableSlot::withoutGlobalScopes()->count())->toBe(0);
})->with([
    'ends before it starts' => [['ends_at' => '07:00'], 'ends_at'],
    'no day' => [['weekdays' => []], 'weekdays'],
    'no such day' => [['weekdays' => [7]], 'weekdays.0'],
    'unsafe link' => [['live_url' => 'javascript:alert(1)'], 'live_url'],
]);

test('nothing of another madrasa can be used or changed', function () {
    $other = Tenant::create(['name' => 'Other Madrasa']);
    $class = owned($other, MadrasaClass::class, ['name' => 'Secret', 'type' => 'dars_e_nizami', 'session' => '1448', 'is_active' => true]);
    $subject = owned($other, Subject::class, ['name' => 'Fiqh', 'class_id' => $class->id, 'is_active' => true]);
    $section = owned($other, StudentSection::class, ['name' => 'X', 'class_id' => $class->id, 'is_active' => true]);
    $slot = owned($other, TimetableSlot::class, ['class_id' => $class->id, 'weekday' => 1, 'starts_at' => '08:00:00', 'ends_at' => '09:00:00']);
    $stranger = member($other, Tenant::ROLE_STAFF);

    openAs($this->owner, $this->madrasa);
    $this->post('/admin/timetable', [...$this->period, 'class_id' => $class->id])->assertSessionHasErrors('class_id');
    $this->post('/admin/timetable', [...$this->period, 'subject_id' => $subject->id])->assertSessionHasErrors('subject_id');
    $this->post('/admin/timetable', [...$this->period, 'section_id' => $section->id])->assertSessionHasErrors('section_id');
    $this->post('/admin/timetable', [...$this->period, 'teacher_id' => $stranger->id])->assertSessionHasErrors('teacher_id');
    $this->get('/admin/timetable?class_id='.$class->id)->assertNotFound();
    $this->patch("/admin/timetable/{$slot->id}", [...$this->period, 'weekday' => 1])->assertNotFound();
    $this->delete("/admin/timetable/{$slot->id}")->assertNotFound();

    expect(TimetableSlot::withoutGlobalScopes()->pluck('id')->all())->toBe([$slot->id]);
});

test('a branch admin sets the timetable of their own branch only', function () {
    $city = Branch::query()->create(['tenant_id' => $this->madrasa->id, 'name' => 'City']);
    $village = Branch::query()->create(['tenant_id' => $this->madrasa->id, 'name' => 'Village']);
    $mine = owned($this->madrasa, MadrasaClass::class, ['name' => 'City class', 'branch_id' => $city->id, 'type' => 'dars_e_nizami', 'session' => '1448', 'is_active' => true]);
    $theirs = owned($this->madrasa, MadrasaClass::class, ['name' => 'Village class', 'branch_id' => $village->id, 'type' => 'dars_e_nizami', 'session' => '1448', 'is_active' => true]);
    $subject = owned($this->madrasa, Subject::class, ['name' => 'Sarf', 'class_id' => $mine->id, 'is_active' => true]);
    $slot = owned($this->madrasa, TimetableSlot::class, ['class_id' => $theirs->id, 'weekday' => 1, 'starts_at' => '08:00:00', 'ends_at' => '09:00:00']);
    $villager = member($this->madrasa, Tenant::ROLE_STAFF, $village);
    $admin = member($this->madrasa, Tenant::ROLE_BRANCH_ADMIN, $city);
    $period = [...$this->period, 'class_id' => $mine->id, 'subject_id' => $subject->id];

    openAs($admin, $this->madrasa);
    $this->get('/admin/timetable')->assertInertia(fn (Assert $page) => $page->has('classes', 1)->where('classId', $mine->id)->where('canSetUp', false));
    $this->post('/admin/timetable', $period)->assertSessionHasNoErrors();
    $this->post('/admin/timetable', [...$period, 'weekdays' => [3], 'teacher_id' => $villager->id])->assertSessionHasErrors('teacher_id');
    // Another branch's class, and one that has no branch.
    foreach ([$theirs->id, $this->class->id] as $classId) {
        $this->get("/admin/timetable?class_id={$classId}")->assertNotFound();
        $this->post('/admin/timetable', [...$period, 'class_id' => $classId])->assertSessionHasErrors('class_id');
    }
    $this->delete("/admin/timetable/{$slot->id}")->assertNotFound();
});

test('teachers read their own periods and cannot set any', function () {
    openAs($this->owner, $this->madrasa)->post('/admin/timetable', $this->period);
    owned($this->madrasa, TimetableSlot::class, ['class_id' => $this->class->id, 'weekday' => 3, 'starts_at' => '08:00:00', 'ends_at' => '09:00:00']);

    openAs($this->teacher, $this->madrasa)->get('/teacher/timetable')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('canManage', false)
        ->where('canSetUp', false)
        ->has('slots', 2)
        ->where('slots.0.className', 'Ula'));
    $this->get('/admin/timetable')->assertForbidden();
    $this->post('/admin/timetable', $this->period)->assertForbidden();
    $this->get('/staff/dashboard')->assertInertia(fn (Assert $page) => $page->where('weeklyTimetable.0.subject', 'Nahw'));

    foreach ([Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT, Tenant::ROLE_ACCOUNTANT, Tenant::ROLE_COMPUTER_OPERATOR] as $role) {
        $user = member($this->madrasa, $role);
        openAs($user, $this->madrasa)->post('/admin/timetable', $this->period)->assertForbidden();
        $this->get('/teacher/timetable')->assertForbidden();
    }
});

test('a student sees the periods of their class and section, and the hours they attended', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-23 12:00', 'Asia/Karachi')); // a Wednesday
    [$a, $b] = [
        owned($this->madrasa, StudentSection::class, ['name' => 'A', 'class_id' => $this->class->id, 'is_active' => true]),
        owned($this->madrasa, StudentSection::class, ['name' => 'B', 'class_id' => $this->class->id, 'is_active' => true]),
    ];
    foreach ([[null, '08:00:00', '09:30:00'], [$a->id, '10:00:00', '11:00:00'], [$b->id, '10:00:00', '11:00:00']] as [$section, $from, $to]) {
        owned($this->madrasa, TimetableSlot::class, ['class_id' => $this->class->id, 'section_id' => $section, 'subject_id' => $this->subject->id, 'weekday' => 3, 'starts_at' => $from, 'ends_at' => $to]);
    }
    $user = member($this->madrasa, Tenant::ROLE_STUDENT);
    $student = owned($this->madrasa, Student::class, ['name' => 'Bilal', 'status' => 'active', 'user_id' => $user->id, 'class_id' => $this->class->id, 'section_id' => $a->id]);
    // A legacy daily register covers the whole timetable. A morning register
    // credits only its share of the day when sessions have no fixed times.
    owned($this->madrasa, Attendance::class, ['student_id' => $student->id, 'class_id' => $this->class->id, 'section_id' => $a->id, 'date' => '2026-12-23', 'session' => 'daily', 'status' => 'present']);

    openAs($user, $this->madrasa)->get('/student/timetable')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('timetable', 2)
        ->where('timetable.0.subject', 'Nahw'));
    $this->get('/student/dashboard')->assertInertia(fn (Assert $page) => $page->where('studyHours.thisWeek', 2.5));
});

test('a parent reads the timetable of their own child, without the other section or another class', function () {
    [$a, $b] = [
        owned($this->madrasa, StudentSection::class, ['name' => 'A', 'class_id' => $this->class->id, 'is_active' => true]),
        owned($this->madrasa, StudentSection::class, ['name' => 'B', 'class_id' => $this->class->id, 'is_active' => true]),
    ];
    $otherClass = owned($this->madrasa, MadrasaClass::class, ['name' => 'Saniya', 'type' => 'dars_e_nizami', 'session' => '1448', 'is_active' => true]);
    $slot = ['class_id' => $this->class->id, 'subject_id' => $this->subject->id, 'teacher_id' => $this->teacher->id, 'weekday' => 1, 'room' => 'Room 1'];
    owned($this->madrasa, TimetableSlot::class, [...$slot, 'starts_at' => '08:00:00', 'ends_at' => '09:00:00', 'live_url' => 'https://example.com/class']);
    owned($this->madrasa, TimetableSlot::class, [...$slot, 'section_id' => $a->id, 'starts_at' => '10:00:00', 'ends_at' => '11:00:00', 'live_url' => 'javascript:alert(1)']);
    owned($this->madrasa, TimetableSlot::class, [...$slot, 'section_id' => $b->id, 'starts_at' => '12:00:00', 'ends_at' => '13:00:00']);
    owned($this->madrasa, TimetableSlot::class, [...$slot, 'class_id' => $otherClass->id, 'starts_at' => '14:00:00', 'ends_at' => '15:00:00']);

    $parent = member($this->madrasa, Tenant::ROLE_PARENT);
    $child = owned($this->madrasa, Student::class, ['name' => 'Bilal', 'status' => 'active', 'class_id' => $this->class->id, 'section_id' => $a->id]);
    $noClass = owned($this->madrasa, Student::class, ['name' => 'Umar', 'status' => 'active']);
    $stranger = owned($this->madrasa, Student::class, ['name' => 'Zaid', 'status' => 'active', 'class_id' => $this->class->id]);
    foreach ([$child, $noClass] as $own) {
        owned($this->madrasa, StudentGuardian::class, ['student_id' => $own->id, 'user_id' => $parent->id, 'name' => 'Father', 'relationship' => 'Father']);
    }

    openAs($parent, $this->madrasa)->get("/parent/children/{$child->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('timetable', 2)
        ->where('timetable.0.startsAt', '08:00')
        ->where('timetable.0.subject', 'Nahw')
        ->where('timetable.0.teacher', $this->teacher->name)
        ->where('timetable.0.liveUrl', 'https://example.com/class')
        ->where('timetable.1.startsAt', '10:00')
        ->where('timetable.1.liveUrl', null));
    $this->get("/parent/children/{$noClass->id}")->assertOk()->assertInertia(fn (Assert $page) => $page->has('timetable', 0));
    $this->get("/parent/children/{$stranger->id}")->assertNotFound();

    $elsewhere = Tenant::create(['name' => 'Another Madrasa']);
    openAs(member($elsewhere, Tenant::ROLE_PARENT), $elsewhere)->get("/parent/children/{$child->id}")->assertNotFound();
});

test('the page opens on the running session, or on the session of the class that is asked for', function () {
    $session = fn (string $name, bool $current) => owned($this->madrasa, AcademicSession::class, [
        'name' => $name, 'code' => $name, 'starts_at' => $current ? '2026-06-17' : '2025-06-27', 'ends_at' => $current ? '2027-06-05' : '2026-06-16', 'is_active' => true, 'is_current' => $current,
    ]);
    $past = $session('1447-1448', false);
    $current = $session('1448-1449', true);
    $old = owned($this->madrasa, MadrasaClass::class, ['name' => 'Aula', 'type' => 'dars_e_nizami', 'academic_session_id' => $past->id, 'session' => $past->name, 'is_active' => true]);
    $this->class->forceFill(['academic_session_id' => $current->id])->saveQuietly();

    openAs($this->owner, $this->madrasa)->get('/admin/timetable')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('sessionId', $current->id)->where('classId', $this->class->id));
    $this->get("/admin/timetable?class_id={$old->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('sessionId', $past->id)->where('classId', $old->id));

    $this->post('/admin/timetable', [...$this->period, 'weekdays' => []])->assertSessionHasErrors(['weekdays' => 'Choose at least one day.']);
});

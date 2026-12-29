<?php

use App\Models\AcademicActivity;
use App\Models\AcademicSession;
use App\Models\MadrasaClass;
use App\Models\StudentEnrollment;
use App\Models\StudentSection;
use App\Models\Subject;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Page;

test('a session is made with its own code and dates', function () {
    $a = academy();

    openAs($a['owner'], $a['tenant'])->post(route('admin.academic-sessions.store'), [
        'name' => '2028-29', 'code' => 'S28', 'starts_at' => '2028-04-01', 'ends_at' => '2029-03-31',
        'admissions_open_at' => '2028-03-01', 'admissions_close_at' => '2028-04-30', 'is_active' => true, 'is_current' => false,
    ])->assertSessionHasNoErrors()->assertRedirect();

    $session = AcademicSession::query()->where('code', 'S28')->firstOrFail();
    expect($session->starts_at?->toDateString())->toBe('2028-04-01')
        ->and($session->is_current)->toBeFalse()
        ->and(AcademicSession::query()->current()->sole()->id)->toBe($a['now']->id)
        ->and(AcademicActivity::query()->where('action', 'created')->where('title', '2028-29')->exists())->toBeTrue();
});

test('sessions can be searched by their Hijri label', function () {
    $a = academy();
    $a['now']->update(['hijri_label' => '1448-1449 AH']);

    openAs($a['owner'], $a['tenant'])
        ->get(route('admin.academic-sessions.index', ['search' => '1448-1449', 'sort' => 'name', 'direction' => 'asc']))
        ->assertOk()
        ->assertInertia(fn (Page $page) => $page
            ->component('admin/academic-sessions')
            ->has('sessions.data', 1)
            ->where('sessions.total', 1)
            ->where('sessions.data.0.id', $a['now']->id)
            ->where('filters.search', '1448-1449'));
});

test('inactive sessions can be filtered in the management table', function () {
    $a = academy();
    $inactive = AcademicSession::create([
        'name' => 'Inactive year',
        'code' => 'INACTIVE',
        'is_active' => false,
        'is_current' => false,
    ]);

    openAs($a['owner'], $a['tenant'])
        ->get(route('admin.academic-sessions.index', ['status' => 'inactive']))
        ->assertOk()
        ->assertInertia(fn (Page $page) => $page
            ->has('sessions.data', 1)
            ->where('sessions.data.0.id', $inactive->id));
});

test('session sorting ignores unrecognized column expressions', function () {
    $a = academy();

    openAs($a['owner'], $a['tenant'])
        ->get(route('admin.academic-sessions.index', ['sort' => 'name desc;drop table academic_sessions']))
        ->assertOk()
        ->assertInertia(fn (Page $page) => $page->component('admin/academic-sessions'));
});

test('dates that cannot be right are refused', function (array $change, string $field) {
    $a = academy();

    openAs($a['owner'], $a['tenant'])->post(route('admin.academic-sessions.store'), [
        'name' => '2028-29', 'starts_at' => '2028-04-01', 'ends_at' => '2029-03-31', 'is_active' => true, 'is_current' => false, ...$change,
    ])->assertSessionHasErrors($field);

    expect(AcademicSession::query()->where('name', '2028-29')->exists())->toBeFalse();
})->with([
    'ends before it starts' => [['ends_at' => '2028-03-31'], 'ends_at'],
    'admissions close before they open' => [['admissions_open_at' => '2028-05-01', 'admissions_close_at' => '2028-04-01'], 'admissions_close_at'],
    'admissions after the end' => [['admissions_open_at' => '2028-05-01', 'admissions_close_at' => '2029-05-01'], 'admissions_close_at'],
    'a code that is taken' => [['code' => '2026'], 'code'],
    'current but not active' => [['is_active' => false, 'is_current' => true], 'is_current'],
]);

test('there is only ever one current session', function () {
    $a = academy();

    openAs($a['owner'], $a['tenant'])->post(route('admin.academic-sessions.current', $a['next']))->assertSessionHasNoErrors();
    expect(AcademicSession::query()->current()->sole()->id)->toBe($a['next']->id);

    // Changing the name of another active session does not make that one current.
    openAs($a['owner'], $a['tenant'])->patch(route('admin.academic-sessions.update', $a['now']), ['name' => '2026-27 A', 'is_active' => true])->assertSessionHasNoErrors();
    expect(AcademicSession::query()->current()->sole()->id)->toBe($a['next']->id);
});

test('an inactive or closed session cannot become the current one', function () {
    $a = academy();
    $a['next']->update(['is_active' => false]);

    openAs($a['owner'], $a['tenant'])->post(route('admin.academic-sessions.current', $a['next']))->assertSessionHasErrors('session');
    expect($a['now']->refresh()->is_current)->toBeTrue();
});

test('a session with open places cannot be closed', function () {
    $a = academy();
    $student = studentIn(classIn($a, 'Class 1'), 'Bilal');

    openAs($a['owner'], $a['tenant'])->post(route('admin.academic-sessions.close', $a['now']), ['confirmed' => true])->assertSessionHasErrors('session');

    expect($a['now']->refresh()->closed_at)->toBeNull()
        ->and($student->refresh()->class_id)->not->toBeNull();
});

test('closing keeps every record, and opening again brings the classes back', function () {
    $a = academy();
    $class = classIn($a, 'Class 1');
    $student = studentIn($class, 'Bilal');
    StudentEnrollment::query()->where('student_id', $student->id)->update(['status' => 'completed', 'ended_at' => now()->toDateString()]);
    $before = [StudentEnrollment::query()->count(), MadrasaClass::query()->count()];

    openAs($a['owner'], $a['tenant'])->post(route('admin.academic-sessions.close', $a['now']), [
        'confirmed' => true, 'next_session_id' => $a['next']->id, 'archive_classes' => true,
    ])->assertSessionHasNoErrors();

    expect($a['now']->refresh()->operationalStatus())->toBe('completed')
        ->and($a['now']->is_current)->toBeFalse()
        ->and($a['next']->refresh()->is_current)->toBeTrue()
        ->and($class->refresh()->is_active)->toBeFalse()
        ->and([StudentEnrollment::query()->count(), MadrasaClass::query()->count()])->toBe($before);

    // Nothing can be changed in a closed session.
    openAs($a['owner'], $a['tenant'])->patch(route('admin.academic-sessions.update', $a['now']), ['name' => 'Other', 'is_active' => true])->assertSessionHasErrors('is_active');

    openAs($a['owner'], $a['tenant'])->post(route('admin.academic-sessions.reopen', $a['now']))->assertSessionHasNoErrors();
    expect($a['now']->refresh()->closed_at)->toBeNull()
        ->and($a['now']->is_current)->toBeFalse()
        ->and($class->refresh()->is_active)->toBeTrue();
});

test('closing needs the tick of the person who does it', function () {
    $a = academy();

    openAs($a['owner'], $a['tenant'])->post(route('admin.academic-sessions.close', $a['now']))->assertSessionHasErrors('confirmed');
    expect($a['now']->refresh()->closed_at)->toBeNull();
});

test('only a closed session goes to the archive', function () {
    $a = academy();

    openAs($a['owner'], $a['tenant'])->post(route('admin.academic-sessions.archive', $a['now']))->assertSessionHasErrors('session');
    openAs($a['owner'], $a['tenant'])->post(route('admin.academic-sessions.close', $a['now']), ['confirmed' => true])->assertSessionHasNoErrors();
    openAs($a['owner'], $a['tenant'])->post(route('admin.academic-sessions.archive', $a['now']))->assertSessionHasNoErrors();
    expect($a['now']->refresh()->operationalStatus())->toBe('archived');

    openAs($a['owner'], $a['tenant'])->post(route('admin.academic-sessions.restore', $a['now']))->assertSessionHasNoErrors();
    expect($a['now']->refresh()->operationalStatus())->toBe('completed');
});

test('a session with records cannot be deleted', function () {
    $a = academy();
    classIn($a, 'Class 1');

    openAs($a['owner'], $a['tenant'])->delete(route('admin.academic-sessions.destroy', $a['now']))->assertStatus(422);
    expect(AcademicSession::query()->whereKey($a['now']->id)->exists())->toBeTrue();
});

test('the next session is prepared with classes, sections and subjects, but no students', function () {
    $a = academy();
    $class = classIn($a, 'Class 1', ['class_teacher_id' => $a['teacher']->id]);
    sectionIn($class, 'A', ['capacity' => 20]);
    $subject = Subject::create(['class_id' => $class->id, 'name' => 'Tajweed', 'total_marks' => 100, 'passing_marks' => 40, 'is_active' => true]);
    DB::table('class_subject')->insert(['tenant_id' => $a['tenant']->id, 'class_id' => $class->id, 'subject_id' => $subject->id]);
    studentIn($class, 'Bilal');
    $form = ['from_session_id' => $a['now']->id, 'class_ids' => [$class->id], 'sections' => true, 'subjects' => true, 'teachers' => true];

    openAs($a['owner'], $a['tenant'])->post(route('admin.academic-sessions.prepare', $a['next']), $form)->assertSessionHasNoErrors();
    openAs($a['owner'], $a['tenant'])->post(route('admin.academic-sessions.prepare', $a['next']), $form)->assertSessionHasNoErrors();

    $copy = MadrasaClass::query()->where('academic_session_id', $a['next']->id)->sole();
    expect($copy->name)->toBe('Class 1')
        ->and($copy->class_teacher_id)->toBe($a['teacher']->id)
        ->and(StudentSection::query()->where('class_id', $copy->id)->sole()->capacity)->toBe(20)
        ->and(Subject::query()->where('class_id', $copy->id)->sole()->name)->toBe('Tajweed')
        ->and($copy->students()->count())->toBe(0)
        ->and($class->students()->count())->toBe(1);
});

test('the page of a session shows its own classes and numbers', function () {
    $a = academy();
    $class = classIn($a, 'Class 1');
    classIn($a, 'Later', ['academic_session_id' => $a['next']->id, 'session' => $a['next']->name]);
    studentIn($class, 'Bilal');

    openAs($a['owner'], $a['tenant'])->get(route('admin.academic-sessions.show', $a['now']))->assertOk()
        ->assertInertia(fn (Page $page) => $page->component('admin/academic-session')->has('classes', 1)->where('classes.0.name', 'Class 1'));
});

test('sessions belong to the owner and the admins', function () {
    $a = academy();
    $form = ['name' => '2028-29', 'is_active' => true];

    foreach ([$a['northAdmin'], $a['teacher'], member($a['tenant'], Tenant::ROLE_STUDENT), member($a['tenant'], Tenant::ROLE_PARENT)] as $user) {
        openAs($user, $a['tenant'])->post(route('admin.academic-sessions.store'), $form)->assertForbidden();
        openAs($user, $a['tenant'])->post(route('admin.academic-sessions.close', $a['now']), ['confirmed' => true])->assertForbidden();
        openAs($user, $a['tenant'])->post(route('admin.academic-sessions.current', $a['next']))->assertForbidden();
    }
    expect($a['now']->refresh()->is_current)->toBeTrue()->and($a['now']->closed_at)->toBeNull();
});

test('a session of another madrasa does not exist here', function () {
    $other = academy('Other');
    $a = academy();

    openAs($a['owner'], $a['tenant'])->get(route('admin.academic-sessions.show', $other['now']->id))->assertNotFound();
    openAs($a['owner'], $a['tenant'])->post(route('admin.academic-sessions.close', $other['now']->id), ['confirmed' => true])->assertNotFound();
    openAs($a['owner'], $a['tenant'])->post(route('admin.academic-sessions.prepare', $a['next']), ['from_session_id' => $other['now']->id, 'class_ids' => [1]])->assertSessionHasErrors('from_session_id');
    expect(DB::table('academic_sessions')->where('id', $other['now']->id)->value('closed_at'))->toBeNull();
});

test('the form knows the day of the madrasa, the other current session and what the session holds', function () {
    // Late evening on the server is already the next day in Karachi.
    $this->travelTo(now()->setDate(2027, 5, 1)->setTime(20, 30));
    $a = academy();
    studentIn(classIn($a, 'Class 1'), 'Bilal');

    openAs($a['owner'], $a['tenant'])->get(route('admin.academic-sessions.edit', $a['now']))
        ->assertInertia(fn (Page $page) => $page->component('admin/academic-session-form')
            ->where('today', '2027-05-02')->where('otherCurrent', null)
            ->where('session.classes_count', 1)->where('session.enrollments_count', 1));

    openAs($a['owner'], $a['tenant'])->get(route('admin.academic-sessions.edit', $a['next']))
        ->assertInertia(fn (Page $page) => $page->where('otherCurrent', '2026-27')->where('session.classes_count', 0));

    openAs($a['owner'], $a['tenant'])->get(route('admin.academic-sessions.create'))
        ->assertInertia(fn (Page $page) => $page->where('session', null)->where('otherCurrent', '2026-27'));
});

test('the current session of another madrasa is not named in the form', function () {
    academy('Other');
    $tenant = Tenant::create(['name' => 'New madrasa']);
    $owner = member($tenant, Tenant::ROLE_OWNER);

    openAs($owner, $tenant)->get(route('admin.academic-sessions.create'))
        ->assertInertia(fn (Page $page) => $page->where('otherCurrent', null));
});

test('the form of a closed session leads to its page, where it can be opened again', function () {
    $a = academy();
    openAs($a['owner'], $a['tenant'])->post(route('admin.academic-sessions.close', $a['now']), ['confirmed' => true])->assertSessionHasNoErrors();

    openAs($a['owner'], $a['tenant'])->get(route('admin.academic-sessions.edit', $a['now']))
        ->assertRedirect(route('admin.academic-sessions.show', $a['now']));
});

<?php

use App\Models\AcademicSession;
use App\Models\HomepageSetting;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\TimetableSlot;
use App\Models\User;
use App\Services\HomepageSettings;
use Inertia\Testing\AssertableInertia as Page;

test('the sessions page counts what the current session has and what is missing', function () {
    $a = academy();
    $ready = classIn($a, 'Ready', ['class_teacher_id' => $a['teacher']->id]);
    sectionIn($ready, 'A');
    $subject = subjectIn($ready, 'Tajweed');
    TimetableSlot::create(['class_id' => $ready->id, 'subject_id' => $subject->id, 'weekday' => 1, 'starts_at' => '08:00:00', 'ends_at' => '09:00:00']);
    TimetableSlot::create(['class_id' => $ready->id, 'subject_id' => $subject->id, 'weekday' => 2, 'starts_at' => '08:00:00', 'ends_at' => '09:00:00']);
    studentIn($ready, 'Bilal');
    classIn($a, 'Empty');
    // Neither a class that is off nor one of the next year counts here.
    classIn($a, 'Off', ['is_active' => false]);
    classIn($a, 'Later', ['academic_session_id' => $a['next']->id, 'session' => $a['next']->name]);

    openAs($a['owner'], $a['tenant'])->get(route('admin.academic-sessions.index'))->assertOk()
        ->assertInertia(fn (Page $page) => $page->component('admin/academic-sessions')
            ->has('sessions.data', 2)->where('sessions.total', 2)
            ->where('setup', [
                'classes' => 2, 'sections' => 1, 'subjects' => 1, 'students' => 1,
                'without_teacher' => 1, 'without_subjects' => 1, 'without_timetable' => 1,
            ]));

    openAs($a['owner'], $a['tenant'])->get(route('admin.academic-sessions.show', $a['next']))
        ->assertInertia(fn (Page $page) => $page->where('setup.classes', 1)->where('setup.students', 0));
});

test('without a current session nothing is counted, and a closed one is not prepared', function () {
    $a = academy();
    AcademicSession::query()->update(['is_current' => false]);

    openAs($a['owner'], $a['tenant'])->get(route('admin.academic-sessions.index'))->assertOk()
        ->assertInertia(fn (Page $page) => $page->where('setup', null)->has('sessions.data', 2));

    openAs($a['owner'], $a['tenant'])->post(route('admin.academic-sessions.close', $a['now']), ['confirmed' => true])->assertSessionHasNoErrors();
    openAs($a['owner'], $a['tenant'])->get(route('admin.academic-sessions.show', $a['now']))
        ->assertInertia(fn (Page $page) => $page->where('setup', null));
});

test('records of another madrasa are in none of the numbers', function () {
    $other = academy('Other');
    $theirs = classIn($other, 'Theirs');
    subjectIn($theirs, 'Fiqh');
    studentIn($theirs, 'Umar');
    $a = academy();

    openAs($a['owner'], $a['tenant'])->get(route('admin.academic-sessions.index'))
        ->assertInertia(fn (Page $page) => $page->where('setup.classes', 0)->where('setup.subjects', 0)->where('setup.students', 0));
    openAs($a['owner'], $a['tenant'])->get(route('admin.academic-sessions.create'))
        ->assertInertia(fn (Page $page) => $page->has('others', 2));
    expect(Subject::query()->count())->toBe(0);
});

test('the form knows the years that are there and how the moon of the madrasa differs', function () {
    $a = academy();
    $settings = app(HomepageSettings::class);
    $content = $settings->get();
    $content['prayer']['hijri_offset'] = -1;
    $settings->save($content, $a['owner']);
    expect(HomepageSetting::query()->count())->toBe(1);

    openAs($a['owner'], $a['tenant'])->get(route('admin.academic-sessions.create'))
        ->assertInertia(fn (Page $page) => $page->where('hijriOffset', -1)
            ->has('others', 2)->where('others.0.name', '2027-28')->where('others.1.starts_at', $a['now']->starts_at?->toDateString()));

    // A session is not in the way of itself.
    openAs($a['owner'], $a['tenant'])->get(route('admin.academic-sessions.edit', $a['now']))
        ->assertInertia(fn (Page $page) => $page->has('others', 1)->where('others.0.name', '2027-28'));
});

test('a year chosen by the Islamic months is saved with its dates', function () {
    $a = academy();

    // What the form sends for Shawwal 1448 to Shaban 1449, admissions in the first month.
    openAs($a['owner'], $a['tenant'])->post(route('admin.academic-sessions.store'), [
        'name' => '1448-1449 AH', 'code' => '', 'hijri_label' => '', 'description' => '',
        'starts_at' => '2027-03-09', 'ends_at' => '2028-01-27', 'admissions_open_at' => '2027-03-09', 'admissions_close_at' => '2027-04-07',
        'is_active' => true, 'is_current' => false,
    ])->assertSessionHasNoErrors();

    $session = AcademicSession::query()->where('name', '1448-1449 AH')->firstOrFail();
    expect($session->code)->toBe('1448-1449 AH')
        ->and($session->hijri_label)->toBe('1448-1449 AH')
        ->and($session->ends_at?->toDateString())->toBe('2028-01-27');
});

test('a session starts on the day of the madrasa, not on that of the server', function () {
    // Half past eight in the evening on the server is already the next day in Karachi.
    $this->travelTo(now()->setDate(2027, 5, 1)->setTime(20, 30));
    $a = academy();
    $a['next']->update(['starts_at' => '2027-05-02', 'ends_at' => '2028-04-30']);
    $a['now']->update(['ends_at' => '2027-05-01']);

    expect($a['next']->refresh()->operationalStatus())->toBe('active')
        ->and($a['now']->refresh()->operationalStatus())->toBe('ended');
});

test('only the owner and the admins see the sessions', function (string $role) {
    $a = academy();
    $user = member($a['tenant'], $role);
    expect($user)->toBeInstanceOf(User::class);

    openAs($user, $a['tenant'])->get(route('admin.academic-sessions.index'))->assertForbidden();
    openAs($user, $a['tenant'])->get(route('admin.academic-sessions.create'))->assertForbidden();
})->with([Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT, Tenant::ROLE_STAFF]);

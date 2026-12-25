<?php

use App\Models\Attendance;
use App\Models\Student;
use App\Models\StudentEnrollment;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Page;

test('the class form shows the students and sections that are really there', function () {
    $a = academy();
    $class = classIn($a, 'Class 1', ['capacity' => 30]);
    $section = sectionIn($class, 'A');
    sectionIn($class, 'Old', ['is_active' => false])->forceFill(['archived_at' => now()])->save();
    studentIn($class, 'Bilal', $section);
    studentIn($class, 'Hamza', null, ['status' => 'inactive']);
    studentIn(classIn($a, 'Class 2'), 'Usman');

    openAs($a['owner'], $a['tenant'])->get(route('admin.classes.edit', $class))->assertOk()
        ->assertInertia(fn (Page $page) => $page->component('admin/class-form')
            ->where('class.student_count', 1)
            ->where('class.sections_count', 1)
            ->where('class.session_fixed', true));
});

test('a class without students or records can still move to another session', function () {
    $a = academy();
    $class = classIn($a, 'Class 1');

    openAs($a['owner'], $a['tenant'])->get(route('admin.classes.edit', $class))->assertOk()
        ->assertInertia(fn (Page $page) => $page->where('class.student_count', 0)->where('class.session_fixed', false));
    openAs($a['owner'], $a['tenant'])->patch(route('admin.classes.update', $class), [
        'name' => 'Class 1', 'type' => 'hifz', 'department_id' => $a['department']->id, 'academic_session_id' => $a['next']->id, 'is_active' => true,
    ])->assertSessionHasNoErrors();

    expect($class->refresh()->academic_session_id)->toBe($a['next']->id);
});

test('an older class that knows its session only by name can still be changed', function () {
    $a = academy();
    $class = classIn($a, 'Class 1');
    studentIn($class, 'Bilal');
    DB::table('classes')->where('id', $class->id)->update(['academic_session_id' => null]);

    openAs($a['owner'], $a['tenant'])->get(route('admin.classes.edit', $class))->assertOk()
        ->assertInertia(fn (Page $page) => $page->where('class.academic_session_id', $a['now']->id)->where('class.session_fixed', true));

    $change = ['name' => 'Class One', 'type' => 'hifz', 'department_id' => $a['department']->id, 'is_active' => true];
    openAs($a['owner'], $a['tenant'])->patch(route('admin.classes.update', $class), [...$change, 'academic_session_id' => $a['next']->id])
        ->assertSessionHasErrors('academic_session_id');
    openAs($a['owner'], $a['tenant'])->patch(route('admin.classes.update', $class), [...$change, 'academic_session_id' => $a['now']->id])
        ->assertSessionHasNoErrors();

    expect($class->refresh()->name)->toBe('Class One')->and($class->academic_session_id)->toBe($a['now']->id);
});

test('the section form says when the class cannot change, and the server refuses it too', function (string $record) {
    $a = academy();
    $class = classIn($a, 'Class 1');
    $other = classIn($a, 'Class 2');
    $section = sectionIn($class, 'A');
    $open = fn () => openAs($a['owner'], $a['tenant'])->get(route('admin.sections.edit', $section))->assertOk();
    $open()->assertInertia(fn (Page $page) => $page->component('admin/section-form')->where('section.class_fixed', false));

    // The student has left the section, but its records stay.
    $student = studentIn($class, 'Bilal', $record === 'students' ? $section : null);
    if ($record === 'enrollments') {
        StudentEnrollment::query()->where('student_id', $student->id)->update(['section_id' => $section->id]);
    }
    if ($record === 'attendance') {
        Attendance::create(['student_id' => $student->id, 'class_id' => $class->id, 'section_id' => $section->id, 'date' => now()->toDateString(), 'status' => 'present']);
    }

    $open()->assertInertia(fn (Page $page) => $page->where('section.class_fixed', true)
        ->where('section.active_students_count', $record === 'students' ? 1 : 0));
    openAs($a['owner'], $a['tenant'])->patch(route('admin.sections.update', $section), ['class_id' => $other->id, 'name' => 'A', 'is_active' => true])
        ->assertSessionHasErrors('class_id');

    expect($section->refresh()->class_id)->toBe($class->id)->and(Student::query()->count())->toBe(1);
})->with(['students', 'enrollments', 'attendance']);

<?php

use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentPlacement;
use Inertia\Testing\AssertableInertia as Page;

test('a student without a class gets a place once', function () {
    $a = academy();
    $class = classIn($a, 'Class 1');
    $section = sectionIn($class, 'A');
    $student = Student::create(['name' => 'Bilal', 'gender' => 'male', 'status' => 'active']);
    $form = ['academic_session_id' => $a['now']->id, 'class_id' => $class->id, 'section_id' => $section->id];

    openAs($a['owner'], $a['tenant'])->post(route('admin.enrollments.place', $student), $form)->assertSessionHasNoErrors();
    openAs($a['owner'], $a['tenant'])->post(route('admin.enrollments.place', $student), $form)->assertStatus(422);

    $place = StudentEnrollment::query()->where('student_id', $student->id)->sole();
    expect($place->only(['class_id', 'section_id', 'academic_session_id', 'status']))
        ->toBe(['class_id' => $class->id, 'section_id' => $section->id, 'academic_session_id' => $a['now']->id, 'status' => 'active'])
        ->and($student->refresh()->only(['class_id', 'section_id', 'status']))->toBe(['class_id' => $class->id, 'section_id' => $section->id, 'status' => 'active'])
        ->and(StudentPlacement::query()->where('student_id', $student->id)->sole()->kind)->toBe('enrolled');
});

test('a place must fit the session, the class, the section and the branch', function (Closure $change, string $field) {
    $other = academy('Other');
    $foreign = classIn($other, 'Foreign');
    $a = academy();
    $class = classIn($a, 'Class 1', ['branch_id' => $a['north']->id]);
    $section = sectionIn($class, 'A');
    $student = Student::create(['name' => 'Bilal', 'gender' => 'male', 'status' => 'active', 'branch_id' => $a['north']->id]);

    openAs($a['owner'], $a['tenant'])->post(route('admin.enrollments.place', $student), [
        'academic_session_id' => $a['now']->id, 'class_id' => $class->id, 'section_id' => $section->id, ...$change($a, $foreign, $other),
    ])->assertSessionHasErrors($field);
    expect(StudentEnrollment::query()->exists())->toBeFalse()->and(StudentPlacement::query()->exists())->toBeFalse();
})->with([
    'a class of another madrasa' => [fn ($a, $foreign) => ['class_id' => $foreign->id], 'class_id'],
    'a session of another madrasa' => [fn ($a, $foreign, $other) => ['academic_session_id' => $other['now']->id], 'academic_session_id'],
    'a session the class is not part of' => [fn ($a) => ['academic_session_id' => $a['next']->id], 'academic_session_id'],
    'a section of another class' => [fn ($a) => ['section_id' => sectionIn(classIn($a, 'Class 2', ['branch_id' => $a['north']->id]), 'B')->id], 'section_id'],
    'no section where the class has some' => [fn () => ['section_id' => null], 'section_id'],
    'a class of another branch' => [fn ($a) => ['class_id' => classIn($a, 'South', ['branch_id' => $a['south']->id])->id, 'section_id' => null], 'class_id'],
    'a date still to come' => [fn () => ['effective_on' => now()->addWeek()->toDateString()], 'effective_on'],
]);

test('a full section takes nobody, unless an admin says so', function () {
    $a = academy();
    $class = classIn($a, 'Class 1', ['branch_id' => $a['north']->id]);
    $section = sectionIn($class, 'A', ['capacity' => 1]);
    studentIn($class, 'Bilal', $section);
    $student = Student::create(['name' => 'Hamza', 'gender' => 'male', 'status' => 'active', 'branch_id' => $a['north']->id]);
    $form = ['academic_session_id' => $a['now']->id, 'class_id' => $class->id, 'section_id' => $section->id];

    openAs($a['owner'], $a['tenant'])->post(route('admin.enrollments.place', $student), $form)->assertSessionHasErrors();
    openAs($a['northAdmin'], $a['tenant'])->post(route('admin.enrollments.place', $student), [...$form, 'capacity_override' => true])->assertSessionHasErrors('capacity_override');
    expect($student->refresh()->class_id)->toBeNull();

    openAs($a['owner'], $a['tenant'])->post(route('admin.enrollments.place', $student), [...$form, 'capacity_override' => true])->assertSessionHasNoErrors();
    expect($student->refresh()->section_id)->toBe($section->id);
});

test('changing the section keeps the place and writes the move down', function () {
    $a = academy();
    $class = classIn($a, 'Class 1');
    [$one, $two] = [sectionIn($class, 'A'), sectionIn($class, 'B')];
    $student = studentIn($class, 'Bilal', $one);

    openAs($a['owner'], $a['tenant'])->post(route('admin.enrollments.section', $student), ['section_id' => $two->id, 'reason' => 'Nearer to home'])->assertSessionHasNoErrors();
    openAs($a['owner'], $a['tenant'])->post(route('admin.enrollments.section', $student), ['section_id' => $two->id])->assertSessionHasErrors('section_id');

    $move = StudentPlacement::query()->where('student_id', $student->id)->sole();
    expect(StudentEnrollment::query()->where('student_id', $student->id)->sole()->section_id)->toBe($two->id)
        ->and($student->refresh()->section_id)->toBe($two->id)
        ->and($move->only(['kind', 'from_section_id', 'to_section_id', 'reason']))->toBe(['kind' => 'section_transfer', 'from_section_id' => $one->id, 'to_section_id' => $two->id, 'reason' => 'Nearer to home']);
});

test('several students move together, or nobody does', function () {
    $a = academy();
    $class = classIn($a, 'Class 1');
    $one = sectionIn($class, 'A');
    $two = sectionIn($class, 'B', ['capacity' => 1]);
    $students = [studentIn($class, 'Bilal', $one), studentIn($class, 'Hamza', $one)];
    $ids = array_map(fn (Student $student): int => $student->id, $students);
    $move = fn (array $form) => openAs($a['owner'], $a['tenant'])->post(route('admin.sections.move-students', $one), ['section_id' => $two->id, ...$form]);

    $move(['student_ids' => $ids])->assertSessionHasErrors();
    expect(Student::query()->where('section_id', $one->id)->count())->toBe(2)->and(StudentPlacement::query()->exists())->toBeFalse();

    $two->update(['capacity' => 2]);
    $move(['student_ids' => $ids])->assertSessionHasNoErrors();
    expect(Student::query()->where('section_id', $two->id)->count())->toBe(2)->and(StudentPlacement::query()->count())->toBe(2);

    // They are not in the first section any more.
    $move(['student_ids' => $ids])->assertSessionHasErrors('student_ids');
});

test('changing the class ends one place and starts another', function () {
    $a = academy();
    $one = classIn($a, 'Class 1');
    $two = classIn($a, 'Class 2');
    $student = studentIn($one, 'Bilal');

    openAs($a['owner'], $a['tenant'])->post(route('admin.students.transfer', $student), [
        'class_id' => $two->id, 'academic_session_id' => $a['now']->id, 'started_at' => now()->toDateString(), 'reason' => 'Better level',
    ])->assertSessionHasNoErrors();

    $places = StudentEnrollment::query()->where('student_id', $student->id)->orderBy('id')->get();
    expect($places->pluck('status')->all())->toBe(['transferred', 'active'])
        ->and($places[0]->ended_at)->not->toBeNull()
        ->and($places->pluck('class_id')->all())->toBe([$one->id, $two->id])
        ->and($student->refresh()->class_id)->toBe($two->id)
        ->and(StudentPlacement::query()->where('student_id', $student->id)->sole()->only(['kind', 'from_class_id', 'to_class_id']))
        ->toBe(['kind' => 'class_transfer', 'from_class_id' => $one->id, 'to_class_id' => $two->id]);
});

test('a student who leaves keeps the whole record', function () {
    $a = academy();
    $class = classIn($a, 'Class 1');
    $student = studentIn($class, 'Bilal');

    openAs($a['owner'], $a['tenant'])->post(route('admin.enrollments.withdraw', $student), [])->assertSessionHasErrors('reason');
    openAs($a['owner'], $a['tenant'])->post(route('admin.enrollments.withdraw', $student), ['reason' => 'Moved away'])->assertSessionHasNoErrors();

    expect($student->refresh()->status)->toBe('withdrawn')
        ->and(StudentEnrollment::query()->where('student_id', $student->id)->sole()->status)->toBe('withdrawn')
        ->and(StudentPlacement::query()->where('student_id', $student->id)->sole()->kind)->toBe('withdrawn');
});

test('an accepted application waits here until the admission form is finished', function () {
    $tenant = admissionMadrasa('Admission');
    $owner = member($tenant, 'owner');
    $place = admissionClass($tenant);
    $application = application($tenant);
    openAs($owner, $tenant)->post(route('admin.admission-applications.accept', $application))->assertSessionHasNoErrors();
    $student = Student::query()->withoutGlobalScopes()->findOrFail($application->refresh()->student_id);

    openAs($owner, $tenant)->get(route('admin.enrollments.index', ['view' => 'pending']))->assertOk()
        ->assertInertia(fn (Page $page) => $page->where('counts.pending', 1)->where('rows.data.0.student_id', $student->id)->where('rows.data.0.student_branch_id', $student->branch_id));
    openAs($owner, $tenant)->get(route('admin.academics.index'))->assertInertia(fn (Page $page) => $page->where('figures.totals.pending', 1)->where('figures.totals.students', 0));

    openAs($owner, $tenant)->patch(route('admin.students.update', $student), finishForm($student, $place))->assertSessionHasNoErrors();

    openAs($owner, $tenant)->get(route('admin.enrollments.index'))->assertOk()
        ->assertInertia(fn (Page $page) => $page->where('counts.pending', 0)->where('counts.enrolled', 1)->where('rows.data.0.class_id', $place['class'])->where('rows.data.0.student_branch_id', $student->branch_id));
    expect(StudentPlacement::query()->withoutGlobalScopes()->where('student_id', $student->id)->sole()->kind)->toBe('enrolled');
});

test('the lists follow the chosen session', function () {
    $a = academy();
    studentIn(classIn($a, 'Class 1'), 'Bilal');
    studentIn(classIn($a, 'Class 2', ['academic_session_id' => $a['next']->id, 'session' => $a['next']->name]), 'Hamza');
    $names = fn (array $query) => openAs($a['owner'], $a['tenant'])->get(route('admin.enrollments.index', $query))->assertOk()
        ->viewData('page')['props']['rows']['data'];

    expect(array_column($names([]), 'student'))->toBe(['Bilal'])
        ->and(array_column($names(['academic_session_id' => $a['next']->id]), 'student'))->toBe(['Hamza'])
        ->and(array_column($names(['academic_session_id' => '']), 'student'))->toBe(['Bilal', 'Hamza']);
});

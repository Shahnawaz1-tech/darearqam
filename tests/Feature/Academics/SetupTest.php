<?php

use App\Models\AdmissionDepartment;
use App\Models\MadrasaClass;
use App\Models\StudentSection;
use App\Models\Subject;
use App\Models\TeacherAssignment;
use App\Models\Tenant;
use App\Services\Academics\TeacherAssignments;
use App\Support\ClassAccess;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Page;

function classForm(array $a, array $change = []): array
{
    return [
        'name' => 'Class 1', 'type' => 'hifz', 'department_id' => $a['department']->id, 'academic_session_id' => $a['now']->id,
        'branch_id' => null, 'capacity' => 30, 'is_active' => true, 'subject_ids' => [], 'teacher_ids' => [], ...$change,
    ];
}

function subjectForm(MadrasaClass $class, array $change = []): array
{
    return ['class_id' => $class->id, 'class_ids' => [], 'name' => 'Fiqh', 'is_active' => true, 'total_marks' => 100, 'passing_marks' => 40, ...$change];
}

test('a department is made once, whatever the letters look like', function () {
    $a = academy();
    $post = fn (array $form) => openAs($a['owner'], $a['tenant'])->post(route('admin.departments.store'), ['is_active' => true, ...$form]);

    $post(['name' => 'Dars-e-Nizami', 'code' => 'DARS'])->assertSessionHasNoErrors();
    $post(['name' => ' dars-e-nizami ', 'code' => 'DARS2'])->assertSessionHasErrors('name');
    $post(['name' => 'Something else', 'code' => 'DARS'])->assertSessionHasErrors('code');

    expect(AdmissionDepartment::query()->count())->toBe(2);
});

test('two madrasas may have a department of the same name', function () {
    academy('Other');
    $a = academy();
    openAs($a['owner'], $a['tenant'])->post(route('admin.departments.store'), ['name' => 'Nazra', 'code' => 'NAZRA', 'is_active' => true])->assertSessionHasNoErrors();

    expect(DB::table('admission_departments')->where('code', 'HIFZ')->count())->toBe(2);
});

test('a department with classes is kept', function () {
    $a = academy();
    classIn($a, 'Class 1');

    openAs($a['owner'], $a['tenant'])->delete(route('admin.departments.destroy', $a['department']))->assertStatus(422);
    // The page of the browser gets the reason, not an error screen.
    openAs($a['owner'], $a['tenant'])->delete(route('admin.departments.destroy', $a['department']), [], ['X-Inertia' => 'true'])->assertSessionHasErrors('message');
    expect($a['department']->refresh()->exists)->toBeTrue();
});

test('a class is made with its teacher, subjects and seats', function () {
    $a = academy();
    $home = classIn($a, 'Home');
    $subject = Subject::create(['class_id' => $home->id, 'name' => 'Tajweed', 'total_marks' => 100, 'passing_marks' => 40, 'is_active' => true]);

    openAs($a['owner'], $a['tenant'])->post(route('admin.classes.store'), classForm($a, [
        'code' => 'C1', 'class_teacher_id' => $a['teacher']->id, 'subject_ids' => [$subject->id],
    ]))->assertSessionHasNoErrors()->assertRedirect();

    $class = MadrasaClass::query()->where('code', 'C1')->firstOrFail();
    expect($class->capacity)->toBe(30)
        ->and($class->class_teacher_id)->toBe($a['teacher']->id)
        ->and(TeacherAssignment::query()->where('class_id', $class->id)->where('role', 'class_teacher')->whereNull('ended_on')->sole()->user_id)->toBe($a['teacher']->id)
        ->and(app(ClassAccess::class)->allows($a['teacher'], $class->id))->toBeTrue();

    openAs($a['owner'], $a['tenant'])->get(route('admin.classes.show', $class))->assertOk()
        ->assertInertia(fn (Page $page) => $page->component('admin/class')->where('class.name', 'Class 1')->where('subjects.0.id', $subject->id)->where('subjects.0.shared', true));
});

test('a class must fit its department, session, branch and teacher', function (Closure $change, string $field) {
    $other = academy('Other');
    $a = academy();
    classIn($a, 'Taken', ['code' => 'T']);

    openAs($a['owner'], $a['tenant'])->post(route('admin.classes.store'), classForm($a, $change($a, $other)))->assertSessionHasErrors($field);
    expect(MadrasaClass::query()->where('name', 'Class 1')->exists())->toBeFalse();
})->with([
    'a department of another madrasa' => [fn ($a, $other) => ['department_id' => $other['department']->id], 'department_id'],
    'a department that is switched off' => [function ($a) {
        $a['department']->update(['is_active' => false]);

        return [];
    }, 'department_id'],
    'a session of another madrasa' => [fn ($a, $other) => ['academic_session_id' => $other['now']->id], 'academic_session_id'],
    'a branch of another madrasa' => [fn ($a, $other) => ['branch_id' => $other['north']->id], 'branch_id'],
    'a teacher of another madrasa' => [fn ($a, $other) => ['class_teacher_id' => $other['teacher']->id], 'class_teacher_id'],
    'a teacher of another branch' => [fn ($a) => ['branch_id' => $a['north']->id, 'class_teacher_id' => $a['southTeacher']->id], 'class_teacher_id'],
    'a name that is taken' => [fn () => ['name' => 'Taken'], 'name'],
    'a code that is taken' => [fn () => ['code' => 'T'], 'code'],
    'no department' => [fn () => ['department_id' => null], 'department_id'],
]);

test('editing a class keeps its branch, its students and its shared subjects', function () {
    $a = academy();
    $class = classIn($a, 'Class 1', ['branch_id' => $a['north']->id]);
    $student = studentIn($class, 'Bilal');
    $form = collect(classForm($a, ['name' => 'Class One']))->except(['branch_id', 'subject_ids', 'teacher_ids'])->all();

    openAs($a['owner'], $a['tenant'])->patch(route('admin.classes.update', $class), $form)->assertSessionHasNoErrors();

    expect($class->refresh()->only(['name', 'branch_id']))->toBe(['name' => 'Class One', 'branch_id' => $a['north']->id])
        ->and($student->refresh()->class_id)->toBe($class->id);
});

test('the seats of a class cannot go below its students', function () {
    $a = academy();
    $class = classIn($a, 'Class 1');
    studentIn($class, 'Bilal');
    studentIn($class, 'Hamza');

    openAs($a['owner'], $a['tenant'])->patch(route('admin.classes.update', $class), classForm($a, ['capacity' => 1]))->assertSessionHasErrors('capacity');
    openAs($a['owner'], $a['tenant'])->patch(route('admin.classes.update', $class), classForm($a, ['capacity' => 2]))->assertSessionHasNoErrors();
});

test('a class with students is not archived, deleted or switched off', function () {
    $a = academy();
    $class = classIn($a, 'Class 1');
    $student = studentIn($class, 'Bilal');
    $as = fn () => openAs($a['owner'], $a['tenant']);

    $as()->post(route('admin.classes.archive', $class));
    $as()->delete(route('admin.classes.destroy', $class))->assertStatus(422);
    $as()->patch(route('admin.classes.update', $class), classForm($a, ['is_active' => false]))->assertSessionHasErrors('is_active');
    expect($class->refresh()->is_active)->toBeTrue()->and($student->refresh()->class_id)->toBe($class->id);

    $empty = classIn($a, 'Empty');
    $as()->post(route('admin.classes.archive', $empty))->assertSessionHasNoErrors();
    expect($empty->refresh()->archived_at)->not->toBeNull();
    $as()->post(route('admin.classes.restore', $empty))->assertSessionHasNoErrors();
    expect($empty->refresh()->is_active)->toBeTrue()->and($empty->archived_at)->toBeNull();
});

test('a section is made with a teacher and an assistant who can open the class', function () {
    $a = academy();
    $class = classIn($a, 'Class 1');
    $assistant = member($a['tenant'], Tenant::ROLE_STAFF);

    openAs($a['owner'], $a['tenant'])->post(route('admin.sections.store'), [
        'class_id' => $class->id, 'name' => 'A', 'code' => 'A1', 'teacher_id' => $a['teacher']->id, 'assistant_teacher_id' => $assistant->id,
        'room_number' => '12', 'capacity' => 25, 'is_active' => true,
    ])->assertSessionHasNoErrors();

    $section = StudentSection::query()->where('code', 'A1')->firstOrFail();
    expect($section->assistant_teacher_id)->toBe($assistant->id)
        ->and(app(ClassAccess::class)->allows($a['teacher'], $class->id))->toBeTrue()
        ->and(app(ClassAccess::class)->allows($assistant, $class->id))->toBeTrue();

    openAs($a['owner'], $a['tenant'])->get(route('admin.sections.show', $section))->assertOk()
        ->assertInertia(fn (Page $page) => $page->component('admin/section')->where('section.seats_left', 25));
});

test('a section that cannot be right is refused', function (Closure $change, string $field) {
    $other = academy('Other');
    $foreign = classIn($other, 'Foreign');
    $a = academy();
    $class = classIn($a, 'Class 1', ['branch_id' => $a['north']->id]);
    sectionIn($class, 'Taken');

    openAs($a['owner'], $a['tenant'])->post(route('admin.sections.store'), [
        'class_id' => $class->id, 'name' => 'A', 'is_active' => true, ...$change($a, $foreign),
    ])->assertSessionHasErrors($field);
    expect(StudentSection::query()->where('name', 'A')->exists())->toBeFalse();
})->with([
    'a name that is taken' => [fn () => ['name' => 'Taken'], 'name'],
    'a class of another madrasa' => [fn ($a, $foreign) => ['class_id' => $foreign->id], 'class_id'],
    'another branch than the class' => [fn ($a) => ['branch_id' => $a['south']->id], 'branch_id'],
    'one person in both roles' => [fn ($a) => ['teacher_id' => $a['teacher']->id, 'assistant_teacher_id' => $a['teacher']->id], 'assistant_teacher_id'],
    'a teacher of another branch' => [fn ($a) => ['teacher_id' => $a['southTeacher']->id], 'teacher_id'],
    'no seats at all' => [fn () => ['capacity' => 0], 'capacity'],
]);

test('archiving a section with students needs a clear yes and moves nobody', function () {
    $a = academy();
    $class = classIn($a, 'Class 1');
    $section = sectionIn($class, 'A');
    $student = studentIn($class, 'Bilal', $section);

    openAs($a['owner'], $a['tenant'])->post(route('admin.sections.archive', $section))->assertSessionHasErrors('confirmed');
    expect($section->refresh()->is_active)->toBeTrue();

    openAs($a['owner'], $a['tenant'])->post(route('admin.sections.archive', $section), ['confirmed' => true])->assertSessionHasNoErrors();
    expect($section->refresh()->is_active)->toBeFalse()->and($student->refresh()->section_id)->toBe($section->id);

    openAs($a['owner'], $a['tenant'])->delete(route('admin.sections.destroy', $section))->assertStatus(422);
});

test('one subject is taught in several classes', function () {
    $a = academy();
    $one = classIn($a, 'Class 1');
    $two = classIn($a, 'Class 2');

    openAs($a['owner'], $a['tenant'])->post(route('admin.subjects.store'), subjectForm($one, [
        'class_ids' => [$two->id], 'category' => 'Islamic law', 'weekly_periods' => 4, 'is_compulsory' => false, 'teacher_id' => $a['teacher']->id,
    ]))->assertSessionHasNoErrors();

    $subject = Subject::query()->where('name', 'Fiqh')->sole();
    expect($subject->classes()->pluck('classes.id')->sort()->values()->all())->toBe([$one->id, $two->id])
        ->and($subject->is_compulsory)->toBeFalse()
        ->and($subject->weekly_periods)->toBe(4)
        ->and(app(ClassAccess::class)->allows($a['teacher'], $two->id))->toBeTrue();

    // Changing the name leaves the shared class alone.
    openAs($a['owner'], $a['tenant'])->patch(route('admin.subjects.update', $subject), collect(subjectForm($one, ['name' => 'Fiqh 1']))->except('class_ids')->all())->assertSessionHasNoErrors();
    expect($subject->refresh()->classes()->count())->toBe(2);
});

test('a class does not get the same subject twice', function () {
    $a = academy();
    $one = classIn($a, 'Class 1');
    $two = classIn($a, 'Class 2');
    $post = fn (array $form) => openAs($a['owner'], $a['tenant'])->post(route('admin.subjects.store'), $form);

    $post(subjectForm($one, ['class_ids' => [$two->id]]))->assertSessionHasNoErrors();
    $post(subjectForm($two, ['name' => ' FIQH ']))->assertSessionHasErrors('name');
    $post(subjectForm($two, ['name' => 'Hadith', 'passing_marks' => 101]))->assertSessionHasErrors('passing_marks');
    $post(subjectForm($two, ['name' => 'Hadith']))->assertSessionHasNoErrors();

    expect(Subject::query()->count())->toBe(2);
});

test('a subject is shared only inside one branch', function () {
    $a = academy();
    $north = classIn($a, 'North', ['branch_id' => $a['north']->id]);
    $south = classIn($a, 'South', ['branch_id' => $a['south']->id]);

    openAs($a['owner'], $a['tenant'])->post(route('admin.subjects.store'), subjectForm($north, ['class_ids' => [$south->id]]))->assertSessionHasErrors('class_ids');
    openAs($a['owner'], $a['tenant'])->post(route('admin.subjects.store'), subjectForm($north, ['teacher_id' => $a['southTeacher']->id]))->assertSessionHasErrors('teacher_id');
    expect(Subject::query()->exists())->toBeFalse();
});

test('a teacher is given a role, replaced, and the history stays', function () {
    $a = academy();
    $class = classIn($a, 'Class 1');
    $second = member($a['tenant'], Tenant::ROLE_STAFF);
    $assign = fn (?int $id) => openAs($a['owner'], $a['tenant'])->post(route('admin.teacher-assignments.store'), ['role' => 'class_teacher', 'class_id' => $class->id, 'user_id' => $id]);

    $assign($a['teacher']->id)->assertSessionHasNoErrors();
    $assign($second->id)->assertSessionHasNoErrors();

    $history = TeacherAssignment::query()->where('class_id', $class->id)->where('role', 'class_teacher')->orderBy('id')->get();
    expect($class->refresh()->class_teacher_id)->toBe($second->id)
        ->and($history->pluck('user_id')->all())->toBe([$a['teacher']->id, $second->id])
        ->and($history[0]->ended_on)->not->toBeNull()
        ->and($history[1]->ended_on)->toBeNull()
        ->and(app(ClassAccess::class)->allows($a['teacher'], $class->id))->toBeFalse()
        ->and(app(ClassAccess::class)->allows($second, $class->id))->toBeTrue();

    $assign(null)->assertSessionHasNoErrors();
    expect($class->refresh()->class_teacher_id)->toBeNull();
    openAs($a['owner'], $a['tenant'])->get(route('admin.teacher-assignments.index', ['view' => 'history']))->assertOk()
        ->assertInertia(fn (Page $page) => $page->has('history.data', 2));
});

test('the workload counts the current session, and the classes of next year are named with theirs', function () {
    $a = academy();
    $now = classIn($a, 'Class 1', ['class_teacher_id' => $a['teacher']->id]);
    $next = classIn($a, 'Class 1', ['class_teacher_id' => $a['teacher']->id, 'academic_session_id' => $a['next']->id, 'session' => $a['next']->name]);
    foreach ([$now, $next] as $class) {
        Subject::create(['class_id' => $class->id, 'name' => 'Fiqh', 'teacher_id' => $a['teacher']->id, 'weekly_periods' => 4, 'is_active' => true, 'total_marks' => 100, 'passing_marks' => 40]);
        app(TeacherAssignments::class)->sync($class, $a['owner']);
    }
    sectionIn($next, 'A');

    openAs($a['owner'], $a['tenant'])->get(route('admin.teacher-assignments.index', ['view' => 'workload']))->assertOk()
        ->assertInertia(fn (Page $page) => $page
            ->where('workload', function (Collection $rows) use ($a): bool {
                $row = $rows->firstWhere('id', $a['teacher']->id);

                return $row['classes'] === 1 && $row['planned'] === 4 && $row['class_teacher_of'] === ['Class 1'] && $row['subjects'] === ['Fiqh'];
            })
            ->where('classes', fn (Collection $rows): bool => $rows->pluck('other_session', 'id')->all() === [$now->id => null, $next->id => '2027-28']));

    // The section of next year still waits for a teacher, and its class is named with the year.
    openAs($a['owner'], $a['tenant'])->get(route('admin.teacher-assignments.index'))->assertOk()
        ->assertInertia(fn (Page $page) => $page
            ->where('board.0.id', $now->id)->where('board.0.other_session', null)
            ->where('board.1.id', $next->id)->where('board.1.other_session', '2027-28')
            ->where('board.1.sections.0.name', 'A')->where('board.1.sections.0.teacher', null));
});

test('a role goes only to a teacher who may have it', function (Closure $who) {
    $other = academy('Other');
    $a = academy();
    $class = classIn($a, 'Class 1', ['branch_id' => $a['north']->id]);

    openAs($a['owner'], $a['tenant'])->post(route('admin.teacher-assignments.store'), [
        'role' => 'class_teacher', 'class_id' => $class->id, 'user_id' => $who($a, $other),
    ])->assertSessionHasErrors('user_id');
    expect($class->refresh()->class_teacher_id)->toBeNull();
})->with([
    'of another madrasa' => [fn ($a, $other) => $other['teacher']->id],
    'of another branch' => [fn ($a) => $a['southTeacher']->id],
    'who is a student' => [fn ($a) => member($a['tenant'], Tenant::ROLE_STUDENT)->id],
]);

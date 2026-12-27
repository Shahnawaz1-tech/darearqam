<?php

use App\Models\AcademicActivity;
use App\Models\AdmissionDepartment;
use App\Models\MadrasaClass;
use App\Models\StudentSection;
use App\Models\Subject;
use App\Models\TeacherAssignment;
use App\Models\Tenant;
use App\Support\ClassAccess;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Page;

/** What the class form sends: the class, and the sections and subjects written on it. */
function wholeClass(array $a, array $change = []): array
{
    return [
        'name' => 'Class 1', 'type' => 'hifz', 'department_id' => $a['department']->id, 'academic_session_id' => $a['now']->id,
        'branch_id' => null, 'capacity' => 60, 'is_active' => true, 'subject_ids' => [], 'teacher_ids' => [],
        'sections' => [['name' => 'A', 'room_number' => '4', 'capacity' => 30, 'teacher_id' => null], ['name' => 'B', 'room_number' => null, 'capacity' => null, 'teacher_id' => null]],
        'new_subjects' => [['name' => 'Tajweed', 'weekly_periods' => 6, 'teacher_id' => null]], ...$change,
    ];
}

test('a class is saved together with its sections, its subjects and their teachers', function () {
    $a = academy();
    $second = member($a['tenant'], Tenant::ROLE_STAFF);

    openAs($a['owner'], $a['tenant'])->post(route('admin.classes.store'), wholeClass($a, [
        'branch_id' => $a['north']->id,
        'sections' => [['name' => 'A', 'room_number' => '4', 'capacity' => 30, 'teacher_id' => $a['teacher']->id], ['name' => 'B', 'room_number' => null, 'capacity' => null, 'teacher_id' => null]],
        'new_subjects' => [['name' => 'Tajweed', 'weekly_periods' => 6, 'teacher_id' => $second->id], ['name' => 'Fiqh', 'weekly_periods' => null, 'teacher_id' => null]],
    ]))->assertSessionHasNoErrors()->assertRedirect(route('admin.classes.show', MadrasaClass::query()->sole()));

    $class = MadrasaClass::query()->sole();
    $sections = StudentSection::query()->orderBy('sort_order')->get();
    $tajweed = Subject::query()->where('name', 'Tajweed')->sole();
    expect($sections->map->only(['name', 'class_id', 'branch_id', 'room_number', 'capacity', 'teacher_id', 'is_active'])->all())->toBe([
        ['name' => 'A', 'class_id' => $class->id, 'branch_id' => $a['north']->id, 'room_number' => '4', 'capacity' => 30, 'teacher_id' => $a['teacher']->id, 'is_active' => true],
        ['name' => 'B', 'class_id' => $class->id, 'branch_id' => $a['north']->id, 'room_number' => null, 'capacity' => null, 'teacher_id' => null, 'is_active' => true],
    ])
        ->and($tajweed->only(['class_id', 'weekly_periods', 'teacher_id', 'is_active']))->toBe(['class_id' => $class->id, 'weekly_periods' => 6, 'teacher_id' => $second->id, 'is_active' => true])
        ->and((int) $tajweed->total_marks)->toBe(100)->and((int) $tajweed->passing_marks)->toBe(40)
        ->and(DB::table('class_subject')->where('class_id', $class->id)->where('tenant_id', $a['tenant']->id)->count())->toBe(2)
        ->and(DB::table('teacher_subject')->where('subject_id', $tajweed->id)->pluck('teacher_id')->all())->toBe([$second->id])
        // Both can open the class now, and the history says since when and why.
        ->and(app(ClassAccess::class)->allows($a['teacher'], $class->id))->toBeTrue()
        ->and(app(ClassAccess::class)->allows($second, $class->id))->toBeTrue()
        ->and(TeacherAssignment::query()->whereNull('ended_on')->orderBy('role')->pluck('user_id', 'role')->all())->toBe(['section_teacher' => $a['teacher']->id, 'subject_teacher' => $second->id])
        ->and(AcademicActivity::query()->where('action', 'created')->count())->toBe(5);
});

test('sections and subjects are added to a class that is there, and nothing it had is lost', function () {
    $a = academy();
    $class = classIn($a, 'Class 1');
    $old = sectionIn($class, 'A', ['sort_order' => 7]);
    $home = Subject::create(['class_id' => $class->id, 'name' => 'Fiqh', 'teacher_id' => $a['teacher']->id, 'is_active' => true, 'total_marks' => 100, 'passing_marks' => 40]);

    // The class also moves to a branch: its new section goes there too.
    openAs($a['owner'], $a['tenant'])->patch(route('admin.classes.update', $class), wholeClass($a, [
        'branch_id' => $a['north']->id, 'subject_ids' => [$home->id], 'sections' => [['name' => 'B']], 'new_subjects' => [['name' => 'Tajweed']],
    ]))->assertSessionHasNoErrors();

    $new = StudentSection::query()->where('name', 'B')->sole();
    expect($new->sort_order)->toBe(8)->and($new->branch_id)->toBe($a['north']->id)
        ->and($old->refresh()->only(['name', 'sort_order', 'is_active']))->toBe(['name' => 'A', 'sort_order' => 7, 'is_active' => true])
        ->and($home->refresh()->teacher_id)->toBe($a['teacher']->id)
        ->and(Subject::idsByClass([$class->id])->get($class->id))->toHaveCount(2);
});

test('one line that is wrong is named, and nothing at all is saved', function (Closure $change, string $field) {
    $other = academy('Other');
    $a = academy();

    openAs($a['owner'], $a['tenant'])->post(route('admin.classes.store'), wholeClass($a, $change($a, $other)))->assertSessionHasErrors($field);
    expect(MadrasaClass::query()->exists())->toBeFalse()->and(StudentSection::query()->exists())->toBeFalse()->and(Subject::query()->exists())->toBeFalse();
})->with([
    'a section without a name' => [fn () => ['sections' => [['name' => 'A'], ['name' => ' ']]], 'sections.1.name'],
    'a section written twice' => [fn () => ['sections' => [['name' => 'Morning'], ['name' => 'morning']]], 'sections.1.name'],
    'a section without seats' => [fn () => ['sections' => [['name' => 'A', 'capacity' => 0]]], 'sections.0.capacity'],
    'a section teacher of another madrasa' => [fn ($a, $other) => ['sections' => [['name' => 'A', 'teacher_id' => $other['teacher']->id]]], 'sections.0.teacher_id'],
    'a section teacher of another branch' => [fn ($a) => ['branch_id' => $a['north']->id, 'sections' => [['name' => 'A', 'teacher_id' => $a['southTeacher']->id]]], 'sections.0.teacher_id'],
    'a section teacher who is a student' => [fn ($a) => ['sections' => [['name' => 'A', 'teacher_id' => member($a['tenant'], Tenant::ROLE_STUDENT)->id]]], 'sections.0.teacher_id'],
    'a subject without a name' => [fn () => ['new_subjects' => [['name' => null]]], 'new_subjects.0.name'],
    'a subject written twice' => [fn () => ['new_subjects' => [['name' => 'Fiqh'], ['name' => 'FIQH']]], 'new_subjects.1.name'],
    'a subject teacher of another madrasa' => [fn ($a, $other) => ['new_subjects' => [['name' => 'Fiqh', 'teacher_id' => $other['teacher']->id]]], 'new_subjects.0.teacher_id'],
    'a subject teacher of another branch' => [fn ($a) => ['branch_id' => $a['north']->id, 'new_subjects' => [['name' => 'Fiqh', 'teacher_id' => $a['southTeacher']->id]]], 'new_subjects.0.teacher_id'],
    'a line that is no line' => [fn () => ['sections' => ['A']], 'sections.0.name'],
    'more sections than a class can have' => [fn () => ['sections' => array_map(fn (int $number): array => ['name' => "S{$number}"], range(1, 21))], 'sections'],
]);

test('a class does not get a section or subject it already has', function () {
    $a = academy();
    $class = classIn($a, 'Class 1');
    sectionIn($class, 'Morning');
    $shared = Subject::create(['class_id' => classIn($a, 'Class 2')->id, 'name' => 'Nahw', 'is_active' => true, 'total_marks' => 100, 'passing_marks' => 40]);
    Subject::create(['class_id' => $class->id, 'name' => 'Fiqh', 'is_active' => true, 'total_marks' => 100, 'passing_marks' => 40]);
    $save = fn (array $change) => openAs($a['owner'], $a['tenant'])->patch(route('admin.classes.update', $class), wholeClass($a, ['sections' => [], 'new_subjects' => [], ...$change]));

    $save(['sections' => [['name' => '  morning ']]])->assertSessionHasErrors('sections.0.name');
    $save(['new_subjects' => [['name' => 'fiqh']]])->assertSessionHasErrors('new_subjects.0.name');
    // The shared subject is ticked in the same form.
    $save(['subject_ids' => [$shared->id], 'new_subjects' => [['name' => 'Nahw']]])->assertSessionHasErrors('new_subjects.0.name');

    expect(StudentSection::query()->count())->toBe(1)->and(Subject::query()->count())->toBe(2);
});

test('only the owner and the admins write sections and subjects on a class', function (string $role) {
    $a = academy();
    $class = classIn($a, 'Class 1', ['branch_id' => $a['north']->id]);
    $user = $role === Tenant::ROLE_BRANCH_ADMIN ? $a['northAdmin'] : member($a['tenant'], $role);

    openAs($user, $a['tenant'])->post(route('admin.classes.store'), wholeClass($a, ['name' => 'Class 2']))->assertForbidden();
    openAs($user, $a['tenant'])->patch(route('admin.classes.update', $class), wholeClass($a))->assertForbidden();
    openAs($user, $a['tenant'])->get(route('admin.classes.create'))->assertForbidden();
    expect(StudentSection::query()->exists())->toBeFalse()->and(Subject::query()->exists())->toBeFalse();
})->with([Tenant::ROLE_BRANCH_ADMIN, Tenant::ROLE_STAFF, Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT, Tenant::ROLE_ACCOUNTANT]);

test('a class of another madrasa gets nothing', function () {
    $other = academy('Other');
    $foreign = classIn($other, 'Foreign');
    $a = academy();

    openAs($a['owner'], $a['tenant'])->patch(route('admin.classes.update', $foreign), wholeClass($a))->assertNotFound();
    expect(DB::table('student_sections')->count())->toBe(0)->and(DB::table('subjects')->count())->toBe(0);
});

test('the department says which kind of study its classes have', function () {
    $other = academy('Other');
    $a = academy();
    $arabic = AdmissionDepartment::create(['name' => 'Arabic', 'code' => 'LUGHAH', 'is_active' => true]);
    $empty = AdmissionDepartment::create(['name' => 'New', 'code' => 'NEW', 'is_active' => true]);
    foreach (['A' => 'arabic', 'B' => 'arabic', 'C' => 'general'] as $name => $type) {
        classIn($a, $name, ['department_id' => $arabic->id, 'type' => $type]);
    }

    openAs($a['owner'], $a['tenant'])->get(route('admin.classes.create'))->assertOk()
        ->assertInertia(fn (Page $page) => $page->component('admin/class-form')
            ->where('departments', fn (Collection $rows): bool => $rows->pluck('study', 'id')->all() == [$a['department']->id => 'hifz', $arabic->id => 'arabic', $empty->id => null]));
});

test('the forms know the names of this madrasa, and none of another', function () {
    $other = academy('Other');
    $foreign = classIn($other, 'Foreign');
    Subject::create(['class_id' => $foreign->id, 'name' => 'Foreign subject', 'is_active' => true, 'total_marks' => 100, 'passing_marks' => 40]);
    $a = academy();
    $class = classIn($a, 'Class 1');
    $second = classIn($a, 'Class 2');
    classIn($a, 'Old', ['is_active' => false])->forceFill(['archived_at' => now()])->save();
    $subject = Subject::create(['class_id' => $class->id, 'name' => 'Fiqh', 'is_active' => true, 'total_marks' => 100, 'passing_marks' => 40]);
    $subject->classes()->attach($second->id, ['tenant_id' => $a['tenant']->id]);

    openAs($a['owner'], $a['tenant'])->get(route('admin.classes.create'))->assertOk()
        ->assertInertia(fn (Page $page) => $page
            ->where('knownClasses', fn (Collection $rows): bool => $rows->pluck('archived', 'name')->all() == ['Class 1' => false, 'Class 2' => false, 'Old' => true])
            ->where('subjects', fn (Collection $rows): bool => $rows->pluck('name')->all() === ['Fiqh']));
    openAs($a['owner'], $a['tenant'])->get(route('admin.subjects.create'))->assertOk()
        ->assertInertia(fn (Page $page) => $page->component('admin/subject-form')->has('taught', 1)
            ->where('taught.0.name', 'Fiqh')->where('taught.0.class_ids', [$class->id, $second->id]));
    // The subject that is open is not in its own way.
    openAs($a['owner'], $a['tenant'])->get(route('admin.subjects.edit', $subject))->assertOk()
        ->assertInertia(fn (Page $page) => $page->has('taught', 0));
});

test('several sections and subjects are added one after the other', function () {
    $a = academy();
    $class = classIn($a, 'Class 1');
    sectionIn($class, 'A', ['sort_order' => 3]);
    $as = fn () => openAs($a['owner'], $a['tenant']);

    $as()->post(route('admin.sections.store'), ['class_id' => $class->id, 'name' => 'B', 'is_active' => true, 'another' => true])
        ->assertSessionHasNoErrors()->assertRedirect(route('admin.sections.create', ['class_id' => $class->id]));
    $as()->post(route('admin.sections.store'), ['class_id' => $class->id, 'name' => 'C', 'is_active' => true, 'sort_order' => 1])
        ->assertRedirect(route('admin.sections.show', StudentSection::query()->where('name', 'C')->sole()));
    expect(StudentSection::query()->pluck('sort_order', 'name')->all())->toBe(['A' => 3, 'B' => 4, 'C' => 1]);

    $subject = ['class_id' => $class->id, 'class_ids' => [], 'name' => 'Fiqh', 'is_active' => true, 'total_marks' => 100, 'passing_marks' => 40];
    $as()->post(route('admin.subjects.store'), [...$subject, 'another' => true])
        ->assertSessionHasNoErrors()->assertRedirect(route('admin.subjects.create', ['class_id' => $class->id]));
    $as()->post(route('admin.subjects.store'), [...$subject, 'name' => 'Nahw'])->assertRedirect(route('admin.subjects.index', ['class_id' => $class->id]));
});

test('the board shows every role of every class, and who has it', function () {
    $a = academy();
    $class = classIn($a, 'Class 1', ['class_teacher_id' => $a['teacher']->id, 'sort_order' => 1]);
    $second = classIn($a, 'Class 2', ['sort_order' => 2]);
    classIn($a, 'Closed', ['is_active' => false]);
    sectionIn($class, 'A', ['teacher_id' => $a['teacher']->id]);
    sectionIn($class, 'Off', ['is_active' => false]);
    $subject = Subject::create(['class_id' => $class->id, 'name' => 'Fiqh', 'weekly_periods' => 4, 'is_active' => true, 'total_marks' => 100, 'passing_marks' => 40]);
    $subject->classes()->attach($second->id, ['tenant_id' => $a['tenant']->id]);
    $teacher = ['id' => $a['teacher']->id, 'name' => $a['teacher']->name];

    openAs($a['owner'], $a['tenant'])->get(route('admin.teacher-assignments.index'))->assertOk()
        ->assertInertia(fn (Page $page) => $page->component('admin/teacher-assignments')->where('view', 'classes')->where('canManage', true)->has('board', 2)
            ->where('board.0.teacher', $teacher)->has('board.0.sections', 1)->where('board.0.sections.0.teacher', $teacher)->where('board.0.sections.0.assistant', null)
            ->where('board.0.subjects.0', ['id' => $subject->id, 'name' => 'Fiqh', 'teacher' => null, 'periods' => 4, 'also_in' => ['Class 2'], 'only' => null, 'own' => []])
            ->where('board.1.teacher', null)->where('board.1.subjects.0.also_in', ['Class 1']));

    // The teacher of the shared subject changes in both classes at once.
    openAs($a['owner'], $a['tenant'])->post(route('admin.teacher-assignments.store'), ['role' => 'subject_teacher', 'class_id' => $second->id, 'subject_id' => $subject->id, 'user_id' => $a['teacher']->id])
        ->assertSessionHasNoErrors();
    openAs($a['owner'], $a['tenant'])->get(route('admin.teacher-assignments.index'))
        ->assertInertia(fn (Page $page) => $page->where('board.0.subjects.0.teacher', $teacher)->where('board.1.subjects.0.teacher', $teacher));
});

test('a branch admin sees the board of the own branch and cannot change it', function () {
    $other = academy('Other');
    classIn($other, 'Foreign');
    $a = academy();
    $north = classIn($a, 'North class', ['branch_id' => $a['north']->id]);
    $south = classIn($a, 'South class', ['branch_id' => $a['south']->id, 'class_teacher_id' => $a['southTeacher']->id]);
    classIn($a, 'No branch');
    // A row left from before subjects were kept inside one branch.
    $subject = Subject::create(['class_id' => $north->id, 'name' => 'Fiqh', 'is_active' => true, 'total_marks' => 100, 'passing_marks' => 40]);
    $subject->classes()->attach($south->id, ['tenant_id' => $a['tenant']->id]);

    openAs($a['northAdmin'], $a['tenant'])->get(route('admin.teacher-assignments.index'))->assertOk()
        ->assertInertia(fn (Page $page) => $page->where('canManage', false)->has('board', 1)
            ->where('board.0.name', 'North class')->where('board.0.subjects.0.also_in', [])
            ->where('staffUsers', fn (Collection $rows): bool => ! $rows->pluck('id')->contains($a['southTeacher']->id)))
        ->assertDontSee('South class')->assertDontSee('No branch')->assertDontSee('Foreign');
    openAs($a['northAdmin'], $a['tenant'])->post(route('admin.teacher-assignments.store'), ['role' => 'class_teacher', 'class_id' => $north->id, 'user_id' => $a['teacher']->id])->assertForbidden();
    expect($north->refresh()->class_teacher_id)->toBeNull();
});

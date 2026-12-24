<?php

use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentPlacement;
use App\Models\Subject;
use App\Models\Tenant;
use App\Services\Academics\AcademicReports;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Page;

test('the dashboard counts what is really there', function () {
    $other = academy('Other');
    studentIn(classIn($other, 'Foreign'), 'Foreign');
    $a = academy();
    $one = classIn($a, 'Class 1', ['class_teacher_id' => $a['teacher']->id]);
    $two = classIn($a, 'Class 2');
    classIn($a, 'Archived', ['is_active' => false]);
    classIn($a, 'Later', ['academic_session_id' => $a['next']->id, 'session' => $a['next']->name]);
    $full = sectionIn($one, 'A', ['capacity' => 2, 'teacher_id' => $a['teacher']->id]);
    sectionIn($one, 'B', ['capacity' => 10]);
    Subject::create(['class_id' => $one->id, 'name' => 'Fiqh', 'total_marks' => 100, 'passing_marks' => 40, 'is_active' => true]);
    studentIn($one, 'Ahmad', $full);
    studentIn($one, 'Bilal', $full);
    studentIn($two, 'Hamza');
    // Not counted: suspended, left, and deleted.
    studentIn($two, 'Suspended', null, ['status' => 'suspended']);
    StudentEnrollment::query()->where('student_id', studentIn($two, 'Left', null, ['status' => 'withdrawn'])->id)->update(['status' => 'withdrawn']);
    studentIn($two, 'Deleted')->delete();
    Student::create(['name' => 'No class', 'gender' => 'male', 'status' => 'active']);

    openAs($a['owner'], $a['tenant'])->get(route('admin.academics.index'))->assertOk()->assertInertia(fn (Page $page) => $page
        ->component('admin/academics')
        ->where('figures.totals.sessions', 2)
        ->where('figures.totals.current_session', '2026-27')
        ->where('figures.totals.departments', 1)
        ->where('figures.totals.classes', 2)
        ->where('figures.totals.sections', 2)
        ->where('figures.totals.subjects', 1)
        ->where('figures.totals.students', 3)
        ->where('figures.totals.unplaced', 1)
        ->has('figures.attention.classes_without_teacher', 1)
        ->where('figures.attention.classes_without_teacher.0.name', 'Class 2')
        ->has('figures.attention.sections_without_teacher', 1)
        ->has('figures.attention.sections_nearly_full', 1)
        ->where('figures.attention.sections_nearly_full.0.id', $full->id)
        ->where('figures.attention.subjects_without_teacher', 1)
        ->has('figures.attention.classes_without_subjects', 1)
        ->where('figures.classes', fn ($rows) => collect($rows)->pluck('students', 'name')->all() === ['Class 1' => 2, 'Class 2' => 1])
        ->where('figures.departments.0.students', 3));

    openAs($a['owner'], $a['tenant'])->get(route('admin.academics.index', ['academic_session_id' => $a['next']->id]))
        ->assertInertia(fn (Page $page) => $page->where('figures.totals.classes', 1)->where('figures.totals.students', 0));
});

test('a branch admin sees the numbers and records of the own branch only', function () {
    $a = academy();
    $north = classIn($a, 'North 1', ['branch_id' => $a['north']->id]);
    $south = classIn($a, 'South 1', ['branch_id' => $a['south']->id]);
    $nobody = classIn($a, 'No branch');
    $southSection = sectionIn($south, 'S');
    $mine = studentIn($north, 'North student', sectionIn($north, 'N'));
    $theirs = studentIn($south, 'South student', $southSection);
    foreach ([[$north, 'North subject'], [$south, 'South subject']] as [$class, $name]) {
        Subject::create(['class_id' => $class->id, 'name' => $name, 'total_marks' => 100, 'passing_marks' => 40, 'is_active' => true]);
    }
    $as = fn () => openAs($a['northAdmin'], $a['tenant']);

    $as()->get(route('admin.academics.index'))->assertInertia(fn (Page $page) => $page->where('figures.totals.classes', 1)->where('figures.totals.students', 1)->where('figures.sessions', []));
    foreach (['admin.classes.index', 'admin.sections.index', 'admin.subjects.index', 'admin.enrollments.index', 'admin.teacher-assignments.index'] as $name) {
        $as()->get(route($name))->assertOk()->assertDontSee('South 1')->assertDontSee('South student')->assertDontSee('South subject');
    }
    foreach (AcademicReports::for($a['northAdmin']) as $report) {
        $as()->get(route('admin.academics.reports', ['report' => $report]))->assertOk()->assertDontSee('South student')->assertDontSee('South 1');
        $csv = $as()->get(route('admin.academics.reports.export', ['report' => $report, 'branch_id' => $a['south']->id]))->assertOk()->streamedContent();
        expect($csv)->not->toContain('South student')->not->toContain('South 1');
    }

    expect($as()->get(route('admin.classes.show', $south))->status())->toBeIn([403, 404])
        ->and($as()->get(route('admin.classes.show', $nobody))->status())->toBeIn([403, 404])
        ->and($as()->get(route('admin.sections.show', $southSection))->status())->toBeIn([403, 404]);
    $as()->get(route('admin.classes.show', $north))->assertOk();

    foreach (['admin.enrollments.withdraw' => ['reason' => 'x'], 'admin.enrollments.section' => ['section_id' => $southSection->id], 'admin.enrollments.place' => ['class_id' => $south->id, 'academic_session_id' => $a['now']->id]] as $name => $form) {
        expect($as()->post(route($name, $theirs), $form)->status())->toBeIn([403, 404]);
    }
    expect($as()->post(route('admin.sections.move-students', $southSection), ['student_ids' => [$theirs->id], 'section_id' => $southSection->id])->status())->toBeIn([403, 404]);
    expect($theirs->refresh()->status)->toBe('active')->and(StudentPlacement::query()->exists())->toBeFalse()->and($mine->refresh()->status)->toBe('active');
});

test('records of another madrasa are not found', function () {
    $other = academy('Other');
    $foreignClass = classIn($other, 'Foreign');
    $foreignSection = sectionIn($foreignClass, 'F');
    $foreignStudent = studentIn($foreignClass, 'Foreign student', $foreignSection);
    $foreignSubject = Subject::create(['class_id' => $foreignClass->id, 'name' => 'Foreign subject', 'total_marks' => 100, 'passing_marks' => 40, 'is_active' => true]);
    $a = academy();
    $class = classIn($a, 'Class 1');
    $as = fn () => openAs($a['owner'], $a['tenant']);

    $as()->get(route('admin.classes.show', $foreignClass->id))->assertNotFound();
    $as()->patch(route('admin.classes.update', $foreignClass->id), ['name' => 'Mine'])->assertNotFound();
    $as()->post(route('admin.classes.archive', $foreignClass->id))->assertNotFound();
    $as()->get(route('admin.sections.show', $foreignSection->id))->assertNotFound();
    $as()->post(route('admin.sections.archive', $foreignSection->id), ['confirmed' => true])->assertNotFound();
    $as()->patch(route('admin.subjects.update', $foreignSubject->id), ['name' => 'Mine'])->assertNotFound();
    $as()->patch(route('admin.departments.update', $other['department']->id), ['name' => 'Mine', 'code' => 'M', 'is_active' => true])->assertNotFound();
    $as()->post(route('admin.enrollments.withdraw', $foreignStudent->id), ['reason' => 'x'])->assertNotFound();
    $as()->post(route('admin.classes.store'), ['name' => 'X', 'type' => 'hifz', 'department_id' => $a['department']->id, 'academic_session_id' => $a['now']->id, 'subject_ids' => [$foreignSubject->id], 'teacher_ids' => []])->assertSessionHasErrors('subject_ids.0');
    $as()->post(route('admin.teacher-assignments.store'), ['role' => 'subject_teacher', 'class_id' => $class->id, 'subject_id' => $foreignSubject->id])->assertSessionHasErrors('subject_id');

    // A tenant or branch sent by the browser changes nothing.
    $as()->post(route('admin.departments.store'), ['name' => 'New', 'code' => 'NEW', 'is_active' => true, 'tenant_id' => $other['tenant']->id])->assertSessionHasNoErrors();
    expect((int) DB::table('admission_departments')->where('code', 'NEW')->value('tenant_id'))->toBe($a['tenant']->id);

    foreach (AcademicReports::REPORTS as $report) {
        $as()->get(route('admin.academics.reports', ['report' => $report, 'academic_session_id' => '']))->assertOk()->assertDontSee('Foreign');
    }
    expect(DB::table('classes')->where('id', $foreignClass->id)->value('name'))->toBe('Foreign')
        ->and((bool) DB::table('student_sections')->where('id', $foreignSection->id)->value('is_active'))->toBeTrue();
});

test('only the owner and the admins change the setup', function (string $role) {
    $a = academy();
    $class = classIn($a, 'Class 1', ['branch_id' => $a['north']->id]);
    $section = sectionIn($class, 'A');
    $user = $role === Tenant::ROLE_BRANCH_ADMIN ? $a['northAdmin'] : member($a['tenant'], $role);
    $as = fn () => openAs($user, $a['tenant']);

    $as()->post(route('admin.classes.store'), [])->assertForbidden();
    $as()->patch(route('admin.classes.update', $class), [])->assertForbidden();
    $as()->post(route('admin.classes.archive', $class))->assertForbidden();
    $as()->delete(route('admin.classes.destroy', $class))->assertForbidden();
    $as()->post(route('admin.sections.store'), ['class_id' => $class->id])->assertForbidden();
    $as()->post(route('admin.sections.archive', $section), ['confirmed' => true])->assertForbidden();
    $as()->post(route('admin.subjects.store'), [])->assertForbidden();
    $as()->post(route('admin.departments.store'), [])->assertForbidden();
    $as()->delete(route('admin.departments.destroy', $a['department']))->assertForbidden();
    $as()->post(route('admin.teacher-assignments.store'), [])->assertForbidden();
    expect(MadrasaClass::query()->sole()->is_active)->toBeTrue()->and($section->refresh()->is_active)->toBeTrue();
})->with([Tenant::ROLE_BRANCH_ADMIN, Tenant::ROLE_STAFF, Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT, Tenant::ROLE_ACCOUNTANT]);

test('students, parents and accountants do not open the academic office', function (string $role) {
    $a = academy();
    $user = member($a['tenant'], $role);

    foreach (['admin.academics.index', 'admin.academics.reports', 'admin.academics.reports.export', 'admin.academics.reports.print', 'admin.enrollments.index', 'admin.promotions.index', 'admin.departments.index'] as $name) {
        openAs($user, $a['tenant'])->get(route($name))->assertForbidden();
    }
})->with([Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT, Tenant::ROLE_ACCOUNTANT]);

test('each report has the same rows on the page, in the file and on paper', function (string $report, string $expected) {
    $a = academy();
    $class = classIn($a, 'Class 1', ['class_teacher_id' => $a['teacher']->id]);
    [$one, $two] = [sectionIn($class, 'Section A', ['capacity' => 5]), sectionIn($class, 'Section B')];
    $student = studentIn($class, 'Bilal', $one);
    openAs($a['owner'], $a['tenant'])->post(route('admin.enrollments.section', $student), ['section_id' => $two->id])->assertSessionHasNoErrors();
    openAs($a['owner'], $a['tenant'])->post(route('admin.teacher-assignments.store'), ['role' => 'class_teacher', 'class_id' => $class->id, 'user_id' => $a['teacher']->id])->assertSessionHasNoErrors();
    openAs($a['owner'], $a['tenant'])->post(route('admin.subjects.store'), ['class_id' => $class->id, 'name' => 'Fiqh', 'is_active' => true, 'total_marks' => 100, 'passing_marks' => 40])->assertSessionHasNoErrors();
    $next = classIn($a, 'Class 2', ['academic_session_id' => $a['next']->id, 'session' => $a['next']->name]);
    $review = (string) openAs($a['owner'], $a['tenant'])->post(route('admin.promotions.plan'), [
        'from_session_id' => $a['now']->id, 'from_class_id' => $class->id, 'to_session_id' => $a['next']->id, 'outcomes' => [$student->id => 'promote'],
        'promote' => ['class_id' => $next->id], 'effective_on' => now()->toDateString(),
    ])->assertSessionHasNoErrors()->headers->get('Location');
    $this->post($review, ['confirmed' => true])->assertSessionHasNoErrors();
    $query = ['report' => $report, 'academic_session_id' => ''];

    $rows = openAs($a['owner'], $a['tenant'])->get(route('admin.academics.reports', $query))->assertOk()->viewData('page')['props']['rows'];
    $csv = openAs($a['owner'], $a['tenant'])->get(route('admin.academics.reports.export', $query))->assertOk()->streamedContent();
    openAs($a['owner'], $a['tenant'])->get(route('admin.academics.reports.print', $query))->assertOk()->assertSee($expected);

    expect($rows['total'])->toBeGreaterThan(0)
        ->and(json_encode($rows['data'], JSON_UNESCAPED_UNICODE))->toContain($expected)
        ->and($csv)->toContain($expected)
        ->and(substr_count(trim($csv), "\n"))->toBe($rows['total']);
})->with([
    ['sessions', '2026-27'], ['departments', 'Hifz'], ['classes', 'Class 1'], ['sections', 'Section A'], ['students', 'Bilal'],
    ['subjects', 'Fiqh'], ['teachers', 'Class 1'], ['capacity', 'Section A'], ['promotions', 'Bilal'], ['history', 'Section B'],
]);

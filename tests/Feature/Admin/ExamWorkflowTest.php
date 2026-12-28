<?php

use App\Models\Branch;
use App\Models\Exam;
use App\Models\Madrasa;
use App\Models\MadrasaClass;
use App\Models\Result;
use App\Models\Student;
use App\Models\StudentExamSummary;
use App\Models\StudentGuardian;
use App\Models\StudentSection;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

function inMadrasa(Tenant $tenant): void
{
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
}

/** A user re-read from the database, as a real request would load them. */
function examUser(Tenant $tenant, string $role): User
{
    $user = User::factory()->create(['is_parent_account' => $role === Tenant::ROLE_PARENT]);
    $tenant->users()->attach($user->id, ['role' => $role]);

    return $user->fresh();
}

/** One class with two subjects and two students, and an exam for it. */
function examSetup(string $name = 'Exam Madrasa'): array
{
    $tenant = Tenant::create(['name' => $name]);
    inMadrasa($tenant);
    $owner = examUser($tenant, Tenant::ROLE_OWNER);
    $class = MadrasaClass::create(['name' => 'Darja Ula', 'type' => 'general', 'session' => '2026']);
    $fiqh = Subject::create(['class_id' => $class->id, 'name' => 'Fiqh', 'total_marks' => 100, 'passing_marks' => 40, 'is_active' => true]);
    $sarf = Subject::create(['class_id' => $class->id, 'name' => 'Sarf', 'total_marks' => 50, 'passing_marks' => 20, 'is_active' => true]);
    $ali = Student::create(['name' => 'Ali', 'status' => 'active', 'class_id' => $class->id, 'roll_number' => 'R-1', 'registration_number' => 'REG-1']);
    $bilal = Student::create(['name' => 'Bilal', 'status' => 'active', 'class_id' => $class->id, 'roll_number' => 'R-2', 'registration_number' => 'REG-2']);
    $exam = Exam::create(['class_id' => $class->id, 'title' => 'Annual', 'type' => 'annual', 'exam_date' => now()->addWeek()]);

    return compact('tenant', 'owner', 'class', 'fiqh', 'sarf', 'ali', 'bilal', 'exam');
}

function mark(Student $student, Subject $subject, ?int $marks, bool $absent = false): array
{
    return ['student_id' => $student->id, 'subject_id' => $subject->id, 'marks' => $marks, 'absent' => $absent];
}

function as_(object $test, array $data, string $who = 'owner'): object
{
    return $test->actingAs($data[$who])->withSession(['current_tenant_id' => $data['tenant']->id]);
}

function enterAll(object $test, array $data): void
{
    as_($test, $data)->post(route('admin.exams.marks.store', $data['exam']), ['entries' => [
        mark($data['ali'], $data['fiqh'], 90),
        mark($data['ali'], $data['sarf'], 45),
        mark($data['bilal'], $data['fiqh'], 60),
        mark($data['bilal'], $data['sarf'], null, true),
    ]])->assertSessionHasNoErrors();
}

test('a new exam takes the subjects of its class as papers', function () {
    $data = examSetup();

    as_($this, $data)->post(route('admin.exams.store'), ['class_id' => $data['class']->id, 'title' => 'Mid Term', 'type' => 'midterm'])
        ->assertSessionHasNoErrors();

    $exam = Exam::where('title', 'Mid Term')->sole();
    expect(DB::table('exam_subjects')->where('exam_id', $exam->id)->orderBy('subject')->pluck('total_marks', 'subject')->all())
        ->toBe(['Fiqh' => 100, 'Sarf' => 50]);
});

test('results cannot be published while a student has only some marks', function () {
    $data = examSetup();
    as_($this, $data)->post(route('admin.exams.marks.store', $data['exam']), ['entries' => [mark($data['ali'], $data['fiqh'], 90)]])
        ->assertSessionHasNoErrors();

    as_($this, $data)->post(route('admin.exams.publish', $data['exam']))->assertSessionHasErrors('exam');

    expect($data['exam']->fresh()->is_published)->toBeFalse()
        ->and(StudentExamSummary::count())->toBe(0);
});

test('publishing totals every paper, fails absent students and skips those with no marks', function () {
    $data = examSetup();
    enterAll($this, $data);
    Student::create(['name' => 'No Marks', 'status' => 'active', 'class_id' => $data['class']->id]);

    as_($this, $data)->post(route('admin.exams.publish', $data['exam']))->assertSessionHasNoErrors();

    $ali = StudentExamSummary::where('student_id', $data['ali']->id)->sole();
    $bilal = StudentExamSummary::where('student_id', $data['bilal']->id)->sole();
    expect(StudentExamSummary::count())->toBe(2)
        ->and([$ali->obtained_marks, $ali->total_marks, (float) $ali->percentage, $ali->grade, $ali->passed, $ali->position])->toBe([135, 150, 90.0, 'A+', true, 1])
        ->and([$bilal->obtained_marks, (float) $bilal->percentage, $bilal->passed, $bilal->position])->toBe([60, 40.0, false, 2]);
});

test('each madrasa sets its own grades, pass percentage and position basis', function () {
    $data = examSetup();
    $sectionA = StudentSection::create(['class_id' => $data['class']->id, 'name' => 'Alif']);
    $sectionB = StudentSection::create(['class_id' => $data['class']->id, 'name' => 'Bay']);
    $data['ali']->update(['section_id' => $sectionA->id]);
    $data['bilal']->update(['section_id' => $sectionB->id]);

    as_($this, $data)->patch(route('admin.exams.rules.update'), [
        'grades' => [['name' => 'Jayyid Jiddan', 'min' => 75], ['name' => 'Maqbool', 'min' => 35], ['name' => 'Rasib', 'min' => 0]],
        'pass_percentage' => 95,
        'position_basis' => 'section',
    ])->assertSessionHasNoErrors();
    enterAll($this, $data);
    as_($this, $data)->post(route('admin.exams.publish', $data['exam']))->assertSessionHasNoErrors();

    $ali = StudentExamSummary::where('student_id', $data['ali']->id)->sole();
    expect($ali->grade)->toBe('Jayyid Jiddan')
        ->and($ali->passed)->toBeFalse()
        ->and($ali->position)->toBe(1)
        ->and(StudentExamSummary::where('student_id', $data['bilal']->id)->sole()->position)->toBe(1);
});

test('one grade must start at zero', function () {
    $data = examSetup();

    as_($this, $data)->patch(route('admin.exams.rules.update'), [
        'grades' => [['name' => 'A', 'min' => 80], ['name' => 'B', 'min' => 40]],
        'pass_percentage' => 0,
        'position_basis' => 'class',
    ])->assertSessionHasErrors('grades');
});

test('changing a published mark needs a reason, is audited and keeps the published rules', function () {
    $data = examSetup();
    enterAll($this, $data);
    as_($this, $data)->post(route('admin.exams.publish', $data['exam']));
    $data['tenant']->update(['result_settings' => ['grades' => [['name' => 'New', 'min' => 0]], 'position_basis' => 'class']]);
    $change = ['entries' => [mark($data['ali'], $data['fiqh'], 70)]];

    as_($this, $data)->post(route('admin.exams.marks.store', $data['exam']), $change)->assertSessionHasErrors('reason');
    as_($this, $data)->post(route('admin.exams.marks.store', $data['exam']), [...$change, 'reason' => 'Re-checked the paper'])
        ->assertSessionHasNoErrors();

    $summary = StudentExamSummary::where('student_id', $data['ali']->id)->sole();
    expect($summary->obtained_marks)->toBe(115)
        ->and($summary->grade)->toBe('B')
        ->and(DB::table('exam_result_audits')->where('action', 'post_publish_edit')->value('reason'))->toBe('Re-checked the paper');

    as_($this, $data)->post(route('admin.exams.marks.store', $data['exam']), ['entries' => [mark($data['ali'], $data['fiqh'], null)], 'reason' => 'Clearing the mark'])
        ->assertSessionHasErrors('marks');
});

test('a published result card survives the student moving class', function () {
    $data = examSetup();
    enterAll($this, $data);
    as_($this, $data)->post(route('admin.exams.publish', $data['exam']));
    $next = MadrasaClass::create(['name' => 'Darja Sania', 'type' => 'general', 'session' => '2027']);
    $data['ali']->update(['class_id' => $next->id]);

    as_($this, $data)->get(route('admin.documents.result-cards.print', [$data['exam'], $data['ali']]))
        ->assertOk()->assertSee('Ali')->assertSee('Fiqh')->assertSee('90%');
});

test('the date sheet cannot drop a subject that has marks or change after publishing', function () {
    $data = examSetup();
    $paper = fn (Subject $subject, int $total, ?string $time = null) => ['subject_id' => $subject->id, 'date' => '2026-12-30', 'time' => $time ?? ($subject->is($data['fiqh']) ? '09:00' : '11:00'), 'hall' => 'Hall 1', 'total_marks' => $total, 'passing_marks' => 10];
    as_($this, $data)->post(route('admin.exams.marks.store', $data['exam']), ['entries' => [mark($data['ali'], $data['sarf'], 45)]]);

    as_($this, $data)->put(route('admin.exams.date-sheet.update', $data['exam']), ['papers' => [$paper($data['fiqh'], 100)]])
        ->assertSessionHasErrors('papers');
    as_($this, $data)->put(route('admin.exams.date-sheet.update', $data['exam']), ['papers' => [$paper($data['fiqh'], 100), $paper($data['sarf'], 40)]])
        ->assertSessionHasErrors('papers');
    // A class cannot write two papers at the same hour.
    as_($this, $data)->put(route('admin.exams.date-sheet.update', $data['exam']), ['papers' => [$paper($data['fiqh'], 100), $paper($data['sarf'], 60, '09:00')]])
        ->assertSessionHasErrors(['papers' => 'This class writes the paper of Sarf at 09:00 on that day.']);
    as_($this, $data)->put(route('admin.exams.date-sheet.update', $data['exam']), ['papers' => [$paper($data['fiqh'], 100), $paper($data['sarf'], 60)]])
        ->assertSessionHasNoErrors();

    expect($data['exam']->fresh()->exam_date->toDateString())->toBe('2026-12-30');
    as_($this, $data)->get(route('admin.exams.date-sheet.print', $data['exam']))->assertOk()->assertSee('Hall 1');

    enterAll($this, $data);
    as_($this, $data)->post(route('admin.exams.publish', $data['exam']));
    as_($this, $data)->put(route('admin.exams.date-sheet.update', $data['exam']), ['papers' => [$paper($data['fiqh'], 100), $paper($data['sarf'], 60)]])
        ->assertSessionHasErrors('papers');
});

test('a cancelled exam takes no marks, and published results must be unpublished first', function () {
    $data = examSetup();

    as_($this, $data)->post(route('admin.exams.cancel', $data['exam']), ['reason' => 'Postponed to next term'])->assertSessionHasNoErrors();
    as_($this, $data)->post(route('admin.exams.marks.store', $data['exam']), ['entries' => [mark($data['ali'], $data['fiqh'], 50)]])
        ->assertSessionHasErrors('exam');
    expect(Result::count())->toBe(0);

    as_($this, $data)->post(route('admin.exams.reopen', $data['exam']));
    enterAll($this, $data);
    as_($this, $data)->post(route('admin.exams.publish', $data['exam']));
    as_($this, $data)->post(route('admin.exams.cancel', $data['exam']), ['reason' => 'Cancel after publishing'])->assertSessionHasErrors('reason');
    expect($data['exam']->fresh()->cancelled_at)->toBeNull();
});

test('another madrasa cannot open, mark, publish or print an exam', function () {
    $data = examSetup();
    enterAll($this, $data);
    $other = examSetup('Other Madrasa');

    as_($this, $other)->get(route('admin.exams.show', $data['exam']))->assertNotFound();
    as_($this, $other)->post(route('admin.exams.marks.store', $data['exam']), ['entries' => [mark($data['ali'], $data['fiqh'], 1)]])->assertNotFound();
    as_($this, $other)->post(route('admin.exams.publish', $data['exam']))->assertNotFound();
    as_($this, $other)->get(route('admin.documents.result-cards.print', [$data['exam'], $data['ali']]))->assertNotFound();

    // Its own exam accepts neither our students nor our subjects.
    as_($this, $other)->post(route('admin.exams.marks.store', $other['exam']), ['entries' => [mark($data['ali'], $other['fiqh'], 1)]])->assertForbidden();
    as_($this, $other)->post(route('admin.exams.marks.store', $other['exam']), ['entries' => [mark($other['ali'], $data['fiqh'], 1)]])->assertSessionHasErrors('marks');
    as_($this, $other)->post(route('admin.exams.store'), ['class_id' => $data['class']->id, 'title' => 'Stolen', 'type' => 'test'])->assertSessionHasErrors('class_id');

    inMadrasa($data['tenant']);
    expect(Result::where('exam_id', $data['exam']->id)->where('student_id', $data['ali']->id)->where('subject_id', $data['fiqh']->id)->value('marks_obtained'))->toBe(90);
});

test('a branch admin cannot open a class with no branch and marks only their own students', function () {
    $data = examSetup();
    $madrasa = Madrasa::create(['name' => 'Exam Parent', 'slug' => 'exam-parent']);
    $own = Branch::factory()->create(['madrasa_id' => $madrasa->id, 'tenant_id' => $data['tenant']->id, 'name' => 'North']);
    $far = Branch::factory()->create(['madrasa_id' => $madrasa->id, 'tenant_id' => $data['tenant']->id, 'name' => 'South']);
    $data['ali']->forceFill(['branch_id' => $own->id])->save();
    $data['bilal']->forceFill(['branch_id' => $far->id])->save();
    $admin = examUser($data['tenant'], Tenant::ROLE_BRANCH_ADMIN);
    giveBranch($admin, $own);
    $data['branchAdmin'] = $admin->fresh();
    $marks = fn (string $student) => ['entries' => [mark($data[$student], $data['fiqh'], 55)]];

    // The class belongs to no branch, so it is for the owner and admins only.
    as_($this, $data, 'branchAdmin')->get(route('admin.exams.show', $data['exam']))->assertForbidden();
    as_($this, $data, 'branchAdmin')->post(route('admin.exams.marks.store', $data['exam']), $marks('ali'))->assertForbidden();
    as_($this, $data, 'branchAdmin')->post(route('admin.exams.publish', $data['exam']))->assertForbidden();

    inMadrasa($data['tenant']);
    $data['class']->forceFill(['branch_id' => $own->id])->save();

    as_($this, $data, 'branchAdmin')->get(route('admin.exams.show', $data['exam']))->assertOk()
        ->assertInertia(fn ($page) => $page->has('students', 1)->where('students.0.name', 'Ali'));
    as_($this, $data, 'branchAdmin')->post(route('admin.exams.marks.store', $data['exam']), $marks('ali'))->assertSessionHasNoErrors();
    as_($this, $data, 'branchAdmin')->post(route('admin.exams.marks.store', $data['exam']), $marks('bilal'))->assertForbidden();
    as_($this, $data, 'branchAdmin')->patch(route('admin.exams.rules.update'), [])->assertForbidden();
});

test('an assigned teacher enters marks and an unassigned teacher sees nothing', function () {
    $data = examSetup();
    $data['teacher'] = examUser($data['tenant'], Tenant::ROLE_STAFF);
    $data['stranger'] = examUser($data['tenant'], Tenant::ROLE_STAFF);
    DB::table('teacher_class')->insert(['tenant_id' => $data['tenant']->id, 'user_id' => $data['teacher']->id, 'class_id' => $data['class']->id]);

    as_($this, $data, 'teacher')->get(route('teacher.exams.index'))->assertOk()->assertInertia(fn ($page) => $page->has('exams.data', 1));
    as_($this, $data, 'teacher')->get(route('teacher.exams.show', $data['exam']))->assertOk()
        ->assertInertia(fn ($page) => $page->has('students', 2)->where('can.enterMarks', true)->where('can.edit', false)->where('readiness', null));
    as_($this, $data, 'teacher')->post(route('teacher.exams.marks.store', $data['exam']), ['entries' => [mark($data['ali'], $data['fiqh'], 80)]])
        ->assertSessionHasNoErrors();
    as_($this, $data, 'teacher')->post(route('admin.exams.publish', $data['exam']))->assertForbidden();

    as_($this, $data, 'stranger')->get(route('teacher.exams.index'))->assertOk()->assertInertia(fn ($page) => $page->has('exams.data', 0));
    as_($this, $data, 'stranger')->get(route('teacher.exams.show', $data['exam']))->assertForbidden();
    as_($this, $data, 'stranger')->post(route('teacher.exams.marks.store', $data['exam']), ['entries' => [mark($data['ali'], $data['fiqh'], 1)]])
        ->assertForbidden();
});

test('a parent and a student open only their own published result card', function () {
    $data = examSetup();
    $data['parent'] = examUser($data['tenant'], Tenant::ROLE_PARENT);
    $data['pupil'] = examUser($data['tenant'], Tenant::ROLE_STUDENT);
    $data['ali']->update(['user_id' => $data['pupil']->id]);
    StudentGuardian::create(['student_id' => $data['ali']->id, 'user_id' => $data['parent']->id, 'name' => 'Parent', 'relationship' => 'Father']);
    enterAll($this, $data);

    as_($this, $data, 'parent')->get(route('parent.children.result-card', [$data['ali'], $data['exam']]))->assertNotFound();
    as_($this, $data, 'pupil')->get(route('student.result.print', $data['exam']))->assertNotFound();

    as_($this, $data)->post(route('admin.exams.publish', $data['exam']));

    as_($this, $data, 'parent')->get(route('parent.children.result-card', [$data['ali'], $data['exam']]))->assertOk()->assertSee('Ali');
    as_($this, $data, 'parent')->get(route('parent.children.result-card', [$data['bilal'], $data['exam']]))->assertNotFound();
    as_($this, $data, 'parent')->get(route('parent.children.show', $data['ali']))->assertOk()
        ->assertInertia(fn ($page) => $page->has('resultsHistory', 1)->where('resultsHistory.0.card', true)->has('resultsHistory.0.subjects', 2));
    as_($this, $data, 'pupil')->get(route('student.result.print', $data['exam']))->assertOk()->assertSee('Ali')->assertDontSee('Bilal');
    as_($this, $data, 'pupil')->get(route('student.results'))->assertOk()
        ->assertInertia(fn ($page) => $page->where('resultsHistory.0.percent', 90));
});

test('the result card is right to left in Urdu', function () {
    $data = examSetup();
    enterAll($this, $data);
    as_($this, $data)->post(route('admin.exams.publish', $data['exam']));
    $data['owner']->forceFill(['locale' => 'ur'])->save();

    as_($this, $data)->get(route('admin.exams.result-cards.print', $data['exam']))
        ->assertOk()->assertSee('dir="rtl"', false)->assertSee('رزلٹ کارڈ');
});

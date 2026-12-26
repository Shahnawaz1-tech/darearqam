<?php

use App\Models\Branch;
use App\Models\Exam;
use App\Models\Madrasa;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Two classes with two subjects and two students each, and one empty exam.
 *
 * @return array<string, mixed>
 */
function examOffice(string $name = 'Exam Office'): array
{
    $madrasa = Tenant::create(['name' => $name]);
    app(TenantContext::class)->initialize(new Collection([$madrasa]), $madrasa);
    $owner = member($madrasa, Tenant::ROLE_OWNER);
    [$ula, $sania] = array_map(function (string $className): array {
        $class = MadrasaClass::create(['name' => $className, 'type' => 'general', 'session' => '2026']);

        return [
            'class' => $class,
            'subjects' => array_map(fn (string $subject): Subject => Subject::create(['class_id' => $class->id, 'name' => $subject, 'total_marks' => 100, 'passing_marks' => 40, 'is_active' => true]), ['Fiqh', 'Sarf']),
            'students' => array_map(fn (string $student): Student => Student::create(['name' => $student, 'status' => 'active', 'class_id' => $class->id]), ["Ali $className", "Bilal $className"]),
        ];
    }, ['Ula', 'Sania']);
    $exam = Exam::create(['class_id' => $ula['class']->id, 'title' => 'First term', 'type' => 'midterm', 'exam_date' => now()->addWeek()]);

    return compact('madrasa', 'owner', 'ula', 'sania', 'exam');
}

function officeAs(object $test, array $office, ?User $user = null): object
{
    return $test->actingAs($user ?? $office['owner'])->withSession(['current_tenant_id' => $office['madrasa']->id]);
}

/** A branch that one of the two classes belongs to. */
function officeBranch(array $office, string $slug, string $class): Branch
{
    $campus = Madrasa::create(['name' => $slug, 'slug' => $slug]);
    $branch = Branch::factory()->create(['madrasa_id' => $campus->id, 'tenant_id' => $office['madrasa']->id, 'name' => $slug]);
    $office[$class]['class']->forceFill(['branch_id' => $branch->id])->save();

    return $branch;
}

/** Marks for the class Ula: one list of [fiqh, sarf] for each student. */
function officeMarks(object $test, array $office, array $marks): void
{
    $entries = [];
    foreach ($marks as $at => $row) {
        foreach ($row as $paper => $mark) {
            $entries[] = ['student_id' => $office['ula']['students'][$at]->id, 'subject_id' => $office['ula']['subjects'][$paper]->id, 'marks' => $mark, 'absent' => false];
        }
    }
    officeAs($test, $office)->post(route('admin.exams.marks.store', $office['exam']), ['entries' => $entries])->assertSessionHasNoErrors();
}

test('one form creates the exam for several classes, each with its own subjects', function () {
    $office = examOffice();

    officeAs($this, $office)->post(route('admin.exams.store'), [
        'class_ids' => [$office['ula']['class']->id, $office['sania']['class']->id], 'title' => 'Annual', 'type' => 'annual',
    ])->assertSessionHasNoErrors()->assertRedirect(route('admin.exams.index'));

    $exams = Exam::where('title', 'Annual')->orderBy('class_id')->get();
    expect($exams->pluck('class_id')->all())->toBe([$office['ula']['class']->id, $office['sania']['class']->id])
        ->and(DB::table('exam_subjects')->where('exam_id', $exams[0]->id)->pluck('subject_id')->sort()->values()->all())->toBe(array_column($office['ula']['subjects'], 'id'))
        ->and(DB::table('exam_subjects')->where('exam_id', $exams[1]->id)->pluck('subject_id')->sort()->values()->all())->toBe(array_column($office['sania']['subjects'], 'id'));
});

test('an exam cannot be created for a class of another madrasa', function () {
    $other = examOffice('Other madrasa');
    $office = examOffice();

    officeAs($this, $office)->post(route('admin.exams.store'), [
        'class_ids' => [$office['ula']['class']->id, $other['ula']['class']->id], 'title' => 'Annual', 'type' => 'annual',
    ])->assertSessionHasErrors('class_ids.1');

    expect(Exam::withoutGlobalScopes()->where('title', 'Annual')->exists())->toBeFalse();
});

test('a branch admin creates nothing when one of the classes is not in their branch', function () {
    $office = examOffice();
    $north = officeBranch($office, 'north', 'ula');
    officeBranch($office, 'south', 'sania');
    $admin = member($office['madrasa'], Tenant::ROLE_BRANCH_ADMIN, $north);

    officeAs($this, $office, $admin)->post(route('admin.exams.store'), [
        'class_ids' => [$office['ula']['class']->id, $office['sania']['class']->id], 'title' => 'Annual', 'type' => 'annual',
    ])->assertForbidden();
    expect(Exam::where('title', 'Annual')->exists())->toBeFalse();

    officeAs($this, $office, $admin)->post(route('admin.exams.store'), [
        'class_ids' => [$office['ula']['class']->id], 'title' => 'Annual', 'type' => 'annual',
    ])->assertRedirect()->assertSessionHasNoErrors();
    expect(Exam::where('title', 'Annual')->pluck('class_id')->all())->toBe([$office['ula']['class']->id]);
});

test('an exam with no marks can be deleted with its date sheet', function () {
    $office = examOffice();
    officeAs($this, $office)->post(route('admin.exams.store'), ['class_id' => $office['ula']['class']->id, 'title' => 'By mistake', 'type' => 'test']);
    $exam = Exam::where('title', 'By mistake')->sole();
    expect(DB::table('exam_subjects')->where('exam_id', $exam->id)->count())->toBe(2);

    officeAs($this, $office)->delete(route('admin.exams.destroy', $exam))->assertRedirect(route('admin.exams.index'));

    expect(Exam::find($exam->id))->toBeNull()
        ->and(DB::table('exam_subjects')->where('exam_id', $exam->id)->count())->toBe(0);
});

test('an exam with marks, or whose results were published once, is kept', function () {
    $office = examOffice();
    officeMarks($this, $office, [[70, 60], [50, 30]]);

    officeAs($this, $office)->delete(route('admin.exams.destroy', $office['exam']))->assertSessionHasErrors('exam');

    officeAs($this, $office)->post(route('admin.exams.publish', $office['exam']))->assertSessionHasNoErrors();
    officeAs($this, $office)->delete(route('admin.exams.destroy', $office['exam']))->assertSessionHasErrors('exam');
    officeAs($this, $office)->post(route('admin.exams.unpublish', $office['exam']), ['reason' => 'To be checked'])->assertSessionHasNoErrors();
    DB::table('results')->where('exam_id', $office['exam']->id)->delete();
    officeAs($this, $office)->delete(route('admin.exams.destroy', $office['exam']))->assertSessionHasErrors('exam');

    expect($office['exam']->fresh())->not->toBeNull();
});

test('only the madrasa\'s own administrator deletes an exam', function () {
    $other = examOffice('Other madrasa');
    $office = examOffice();
    $branchAdmin = member($office['madrasa'], Tenant::ROLE_BRANCH_ADMIN, officeBranch($office, 'north', 'ula'));

    // The branch admin may work with this exam, but not delete it.
    officeAs($this, $office, $branchAdmin)->get(route('admin.exams.show', $office['exam']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('can.edit', true)->where('can.delete', false));
    officeAs($this, $office, $branchAdmin)->delete(route('admin.exams.destroy', $office['exam']))->assertForbidden();
    officeAs($this, $office, member($office['madrasa'], Tenant::ROLE_STAFF))->delete(route('admin.exams.destroy', $office['exam']))->assertForbidden();
    officeAs($this, $office)->delete('/admin/exams/'.$other['exam']->id)->assertNotFound();

    expect(Exam::withoutGlobalScopes()->whereKey([$office['exam']->id, $other['exam']->id])->count())->toBe(2);
});

test('the list says how far each exam has come and which papers are next', function () {
    $office = examOffice();
    [$fiqh, $sarf] = $office['ula']['subjects'];
    $paper = fn (Subject $subject, string $date): array => ['subject_id' => $subject->id, 'date' => $date, 'time' => '08:30', 'hall' => null, 'total_marks' => 100, 'passing_marks' => 40];
    officeAs($this, $office)->put(route('admin.exams.date-sheet.update', $office['exam']), ['papers' => [
        $paper($fiqh, now()->subDays(2)->toDateString()), $paper($sarf, now()->addDays(3)->toDateString()),
    ]])->assertSessionHasNoErrors();
    officeMarks($this, $office, [[70, 60], [50]]);

    officeAs($this, $office)->get(route('admin.exams.index'))->assertInertia(fn (Assert $page) => $page
        ->where('exams.data.0.progress.papers', 2)
        ->where('exams.data.0.progress.students', 2)
        ->where('exams.data.0.progress.entered', 3)
        ->where('exams.data.0.progress.expected', 4)
        ->where('exams.data.0.progress.complete', false)
        ->where('exams.data.0.canDelete', false)
        ->where('counts', ['all' => 1, 'draft' => 1, 'published' => 0, 'cancelled' => 0])
        ->has('coming', 1)
        ->where('coming.0.subject', 'Sarf')
        ->where('coming.0.date', now()->addDays(3)->toDateString()));
});

test('an exam with no date yet comes first in the list', function () {
    $office = examOffice();
    $new = Exam::create(['class_id' => $office['sania']['class']->id, 'title' => 'New one', 'type' => 'test']);

    officeAs($this, $office)->get(route('admin.exams.index'))->assertInertia(fn (Assert $page) => $page
        ->where('exams.data.0.id', $new->id)
        ->where('exams.data.1.id', $office['exam']->id));
});

test('a teacher sees no result before it is published, and the office sees a preview', function () {
    $office = examOffice();
    officeMarks($this, $office, [[70, 60], [50]]);
    $teacher = member($office['madrasa'], Tenant::ROLE_STAFF);
    DB::table('teacher_class')->insert(['tenant_id' => $office['madrasa']->id, 'user_id' => $teacher->id, 'class_id' => $office['ula']['class']->id]);
    $exam = $office['exam'];

    officeAs($this, $office)->get(route('admin.exams.show', $exam))->assertInertia(fn (Assert $page) => $page
        ->where('students.0.summary.obtained', 130)
        ->where('students.0.summary.passed', true)
        ->where('students.1.summary', null)
        ->where('analysis.students', 1));
    officeAs($this, $office)->get(route('admin.exams.result-sheet.print', $exam))->assertOk()->assertSee('Ali Ula');
    expect(officeAs($this, $office)->get(route('admin.exams.export', $exam))->streamedContent())->toContain('70,60,130,200,65.00');

    officeAs($this, $office, $teacher)->get(route('teacher.exams.show', $exam))->assertInertia(fn (Assert $page) => $page
        ->where('students.0.marks.'.$office['ula']['subjects'][0]->id.'.marks', 70)
        ->where('students.0.summary', null)
        ->where('analysis', null));
    officeAs($this, $office, $teacher)->get(route('teacher.exams.result-sheet.print', $exam))->assertForbidden();
    expect(officeAs($this, $office, $teacher)->get(route('teacher.exams.export', $exam))->streamedContent())->not->toContain('65.00');
});

test('an exam published long ago without totals gets them by publishing again', function () {
    $office = examOffice();
    officeMarks($this, $office, [[70, 60], [50, 45]]);
    // As old records are: published, but with no result worked out.
    $office['exam']->forceFill(['is_published' => true, 'published_at' => now()])->save();
    $exam = $office['exam'];

    officeAs($this, $office)->get(route('admin.exams.show', $exam))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('students.0.summary', null)->where('can.edit', true));
    officeAs($this, $office)->get(route('admin.exams.result-sheet.print', $exam))->assertNotFound();

    officeAs($this, $office)->post(route('admin.exams.unpublish', $exam), ['reason' => 'Totals are missing'])->assertSessionHasNoErrors();
    officeAs($this, $office)->post(route('admin.exams.publish', $exam))->assertSessionHasNoErrors();

    officeAs($this, $office)->get(route('admin.exams.show', $exam))
        ->assertInertia(fn (Assert $page) => $page->where('students.0.summary.obtained', 130)->where('analysis.students', 2));
});

test('a published result sheet lists the class in order with its totals', function () {
    $office = examOffice();
    officeMarks($this, $office, [[50, 45], [90, 80]]);
    officeAs($this, $office)->post(route('admin.exams.publish', $office['exam']))->assertSessionHasNoErrors();

    officeAs($this, $office)->get(route('admin.exams.result-sheet.print', $office['exam']))->assertOk()
        ->assertSeeInOrder(['Bilal Ula', '170', 'Ali Ula', '95'])
        ->assertDontSee('Ali Sania');
});

test('the blank marks sheet is for one subject or for all, and never shows a mark', function () {
    $office = examOffice();
    officeMarks($this, $office, [[73, 61], [50, 45]]);
    [$fiqh] = $office['ula']['subjects'];

    officeAs($this, $office)->get(route('admin.exams.marks-sheet.print', $office['exam']))->assertOk()
        ->assertSee('Fiqh')->assertSee('Sarf')->assertSee('Ali Ula')->assertDontSee('>73<', false);
    officeAs($this, $office)->get(route('admin.exams.marks-sheet.print', ['exam' => $office['exam'], 'subject_id' => $fiqh->id]))->assertOk()
        ->assertSee('Fiqh')->assertDontSee('Sarf');
    officeAs($this, $office)->get(route('admin.exams.marks-sheet.print', ['exam' => $office['exam'], 'subject_id' => $office['sania']['subjects'][0]->id]))->assertNotFound();
});

test('another madrasa prints neither sheet', function () {
    $other = examOffice('Other madrasa');
    $office = examOffice();

    officeAs($this, $office)->get('/admin/exams/'.$other['exam']->id.'/result-sheet/print')->assertNotFound();
    officeAs($this, $office)->get('/admin/exams/'.$other['exam']->id.'/marks-sheet/print')->assertNotFound();
});

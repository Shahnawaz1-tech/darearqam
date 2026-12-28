<?php

use App\Models\Exam;
use App\Models\ExamRecheck;
use App\Models\ExamResultAudit;
use App\Models\Result;
use App\Models\Student;
use App\Models\StudentExamSummary;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Academics\TeacherAssignments;
use App\Services\OfficeTasks;
use Inertia\Testing\AssertableInertia as Page;

/** Fiqh of class Ula is submitted twice and locked: Ali has 50 and Bilal 60. */
beforeEach(function () {
    $this->here = academy();
    $this->tenant = $this->here['tenant'];
    [$this->owner, $this->teacher] = [$this->here['owner'], $this->here['teacher']];
    $this->colleague = member($this->tenant, Tenant::ROLE_STAFF);
    $this->class = classIn($this->here, 'Ula', ['branch_id' => $this->here['north']->id]);
    [$this->fiqh, $this->sarf] = [subjectIn($this->class, 'Fiqh', $this->teacher), subjectIn($this->class, 'Sarf', $this->colleague)];
    foreach ([$this->fiqh, $this->sarf] as $subject) {
        $subject->update(['total_marks' => 100, 'passing_marks' => 40]);
    }
    [$this->ali, $this->bilal] = [studentIn($this->class, 'Ali'), studentIn($this->class, 'Bilal')];
    $this->exam = Exam::create(['class_id' => $this->class->id, 'title' => 'Mid term', 'type' => 'midterm']);
    $this->as = fn (User $user) => openAs($user, $this->tenant);
    $this->enter = fn (User $user, Subject $subject, Student $student, ?int $marks, array $more = []) => ($this->as)($user)->post(
        route($user->is($this->owner) ? 'admin.exams.marks.store' : 'teacher.exams.marks.store', $this->exam),
        ['entries' => [['student_id' => $student->id, 'subject_id' => $subject->id, 'marks' => $marks, 'absent' => false]], ...$more],
    );
    ($this->enter)($this->teacher, $this->fiqh, $this->ali, 50);
    ($this->enter)($this->teacher, $this->fiqh, $this->bilal, 60);
    foreach ([1, 2] as $attempt) {
        ($this->as)($this->teacher)->post(route('teacher.exams.papers.submit', [$this->exam, $this->fiqh]))->assertSessionHasNoErrors();
    }
    $this->ask = fn (User $user, Subject $subject, Student $student, string $reason = 'Question 3 was added up wrong') => ($this->as)($user)
        ->post(route('teacher.exams.rechecks.store', $this->exam), ['student_id' => $student->id, 'subject_id' => $subject->id, 'reason' => $reason]);
    $this->answer = fn (User $user, ExamRecheck $recheck, bool $approve, ?string $note = null) => ($this->as)($user)
        ->patch(route('admin.rechecks.update', $recheck), ['approve' => $approve, 'note' => $note]);
    $this->correct = fn (User $user, ExamRecheck $recheck, ?int $marks, bool $absent = false) => ($this->as)($user)
        ->post(route('teacher.rechecks.correct', $recheck), ['marks' => $marks, 'absent' => $absent]);
    $this->marksOf = fn (Student $student, Subject $subject): ?int => Result::query()->where(['exam_id' => $this->exam->id, 'student_id' => $student->id, 'subject_id' => $subject->id])->value('marks_obtained');
});

test('an approved recheck opens one mark for one correction and locks it again', function () {
    ($this->ask)($this->teacher, $this->fiqh, $this->ali)->assertSessionHasNoErrors();
    $recheck = ExamRecheck::query()->sole();
    expect([$recheck->status, $recheck->original_marks, $recheck->requested_by])->toBe(['pending', 50, $this->teacher->id])
        ->and($this->owner->notifications()->sole()->data)->toMatchArray(['tenant_id' => $this->tenant->id, 'title' => 'Recheck requested', 'action_url' => '/admin/rechecks'])
        ->and($this->here['northAdmin']->notifications()->count())->toBe(1);
    // Asking opens nothing.
    ($this->correct)($this->teacher, $recheck, 70)->assertSessionHasErrors('marks');
    ($this->enter)($this->teacher, $this->fiqh, $this->ali, 70)->assertSessionHasErrors('marks');

    ($this->as)($this->owner)->get(route('admin.rechecks.index'))->assertOk()->assertInertia(fn (Page $page) => $page->component('exams/rechecks')
        ->has('rechecks.data', 1)->where('rechecks.data.0.student', 'Ali')->where('rechecks.data.0.canDecide', true)->where('counts.pending', 1));
    ($this->answer)($this->owner, $recheck, true, 'Please check page 2 as well')->assertSessionHasNoErrors();
    expect($recheck->refresh()->only(['status', 'decided_by', 'decision_note']))->toBe(['status' => 'approved', 'decided_by' => $this->owner->id, 'decision_note' => 'Please check page 2 as well'])
        ->and($recheck->decided_at)->not->toBeNull()
        ->and($this->teacher->notifications()->sole()->data['title'])->toBe('Recheck approved');

    // The teacher finds the correction beside the student, the office does not.
    $offered = fn (User $user, string $address): array => (array) collect(($this->as)($user)->get(route($address, $this->exam))->assertOk()->viewData('page')['props']['students'])->firstWhere('id', $this->ali->id)['rechecks'];
    expect($offered($this->teacher, 'teacher.exams.show')[$this->fiqh->id])->toBe(['id' => $recheck->id, 'status' => 'approved', 'canCorrect' => true])
        ->and($offered($this->owner, 'admin.exams.show')[$this->fiqh->id]['canCorrect'])->toBeFalse();

    // Only Ali's Fiqh is open, only through the approval, and only for this teacher.
    ($this->enter)($this->teacher, $this->fiqh, $this->bilal, 99)->assertSessionHasErrors('marks');
    ($this->enter)($this->teacher, $this->fiqh, $this->ali, 99)->assertSessionHasErrors('marks');
    ($this->correct)($this->colleague, $recheck, 99)->assertForbidden();
    ($this->correct)($this->teacher, $recheck, 101)->assertSessionHasErrors('marks');
    ($this->correct)($this->teacher, $recheck, null)->assertSessionHasErrors('marks');
    ($this->correct)($this->teacher, $recheck, 65)->assertSessionHasNoErrors();

    $recheck->refresh();
    expect([$recheck->status, $recheck->is_open, $recheck->original_marks, $recheck->corrected_marks, $recheck->corrected_by])->toBe(['corrected', null, 50, 65, $this->teacher->id])
        ->and(($this->marksOf)($this->ali, $this->fiqh))->toBe(65)->and(($this->marksOf)($this->bilal, $this->fiqh))->toBe(60);
    ($this->correct)($this->teacher, $recheck, 80)->assertSessionHasErrors('marks');
    ($this->enter)($this->teacher, $this->fiqh, $this->ali, 80)->assertSessionHasErrors('marks');
    $audit = ExamResultAudit::query()->where('action', 'recheck_corrected')->sole();
    expect([$audit->old_value['marks_obtained'], $audit->new_value['marks_obtained'], $audit->reason, $audit->user_id])->toBe([50, 65, 'Question 3 was added up wrong', $this->teacher->id]);
});

test('a refused request leaves the mark locked and stays on record', function () {
    ($this->ask)($this->teacher, $this->fiqh, $this->ali);
    $recheck = ExamRecheck::query()->sole();
    ($this->answer)($this->here['northAdmin'], $recheck, false, 'The paper was counted twice')->assertSessionHasNoErrors();

    expect($recheck->refresh()->only(['status', 'is_open', 'decided_by']))->toBe(['status' => 'rejected', 'is_open' => null, 'decided_by' => $this->here['northAdmin']->id]);
    ($this->correct)($this->teacher, $recheck, 70)->assertSessionHasErrors('marks');
    ($this->answer)($this->owner, $recheck, true)->assertSessionHasErrors('message');
    // A new request with a better reason is possible, and both are kept.
    ($this->ask)($this->teacher, $this->fiqh, $this->ali, 'Page 5 was not marked')->assertSessionHasNoErrors();
    expect(ExamRecheck::query()->orderBy('id')->pluck('status')->all())->toBe(['rejected', 'pending']);
});

test('a request is only for an own mark that is locked, with a reason, and once at a time', function () {
    ($this->enter)($this->colleague, $this->sarf, $this->ali, 30);
    ($this->ask)($this->colleague, $this->sarf, $this->ali)->assertSessionHasErrors(['recheck' => 'This mark is still open. You can change it yourself.']);
    ($this->ask)($this->colleague, $this->fiqh, $this->ali)->assertForbidden();
    ($this->ask)($this->teacher, $this->fiqh, $this->ali, 'no')->assertSessionHasErrors('reason');
    ($this->ask)(member($this->tenant, Tenant::ROLE_STAFF), $this->fiqh, $this->ali)->assertForbidden();
    ($this->ask)($this->teacher, $this->fiqh, $this->ali)->assertSessionHasNoErrors();
    ($this->ask)($this->teacher, $this->fiqh, $this->ali)->assertSessionHasErrors(['recheck' => 'There is already an open request for this mark.']);
    ($this->ask)($this->teacher, $this->fiqh, $this->bilal)->assertSessionHasNoErrors();
    expect(ExamRecheck::query()->count())->toBe(2);
});

test('only the office of the class answers, and only the asking teacher uses or takes back a request', function () {
    ($this->ask)($this->teacher, $this->fiqh, $this->ali);
    $recheck = ExamRecheck::query()->sole();
    $southAdmin = member($this->tenant, Tenant::ROLE_BRANCH_ADMIN, $this->here['south']);

    ($this->answer)($southAdmin, $recheck, true)->assertForbidden();
    ($this->as)($southAdmin)->get(route('admin.rechecks.index'))->assertInertia(fn (Page $page) => $page->has('rechecks.data', 0));
    ($this->answer)($this->teacher, $recheck, true)->assertForbidden();
    ($this->as)($this->colleague)->get(route('teacher.rechecks.index'))->assertInertia(fn (Page $page) => $page->has('rechecks.data', 0));
    ($this->as)($this->colleague)->delete(route('teacher.rechecks.destroy', $recheck))->assertForbidden();
    $elsewhere = academy('Elsewhere');
    openAs($elsewhere['owner'], $elsewhere['tenant'])->patch(route('admin.rechecks.update', $recheck->id), ['approve' => true])->assertNotFound();
    openAs($elsewhere['owner'], $elsewhere['tenant'])->get(route('admin.rechecks.index'))->assertInertia(fn (Page $page) => $page->has('rechecks.data', 0));
    reopen($this->here);
    expect($recheck->refresh()->status)->toBe('pending');

    ($this->as)($this->teacher)->delete(route('teacher.rechecks.destroy', $recheck))->assertSessionHasNoErrors();
    expect($recheck->refresh()->status)->toBe('withdrawn');
    ($this->answer)($this->owner, $recheck, true)->assertSessionHasErrors('message');
});

test('a published result is corrected the same way and counted again', function () {
    ($this->enter)($this->owner, $this->sarf, $this->ali, 80);
    ($this->enter)($this->owner, $this->sarf, $this->bilal, 80);
    ($this->as)($this->owner)->post(route('admin.exams.publish', $this->exam))->assertSessionHasNoErrors();
    $summary = fn () => StudentExamSummary::query()->where('student_id', $this->ali->id)->sole();
    expect([$summary()->obtained_marks, $summary()->position])->toBe([130, 2]);

    ($this->ask)($this->teacher, $this->fiqh, $this->ali);
    $recheck = ExamRecheck::query()->sole();
    ($this->answer)($this->owner, $recheck, true);
    ($this->correct)($this->teacher, $recheck, 75)->assertSessionHasNoErrors();
    expect([$summary()->obtained_marks, $summary()->position])->toBe([155, 1]);
});

test('the office can take back an approval nobody has used, and its own correction answers the request', function () {
    ($this->ask)($this->teacher, $this->fiqh, $this->ali);
    ($this->ask)($this->teacher, $this->fiqh, $this->bilal);
    [$ali, $bilal] = ExamRecheck::query()->orderBy('id')->get()->all();
    ($this->answer)($this->owner, $ali, true);
    ($this->answer)($this->owner, $ali, false, 'Settled on paper')->assertSessionHasNoErrors();
    ($this->correct)($this->teacher, $ali, 70)->assertSessionHasErrors('marks');

    ($this->enter)($this->owner, $this->fiqh, $this->bilal, 66, ['reason' => 'Counted by the office'])->assertSessionHasNoErrors();
    expect($bilal->refresh()->only(['status', 'corrected_marks', 'corrected_by', 'decided_by']))
        ->toBe(['status' => 'corrected', 'corrected_marks' => 66, 'corrected_by' => $this->owner->id, 'decided_by' => $this->owner->id]);
});

test('an approval ends when the subject goes to another teacher', function () {
    ($this->ask)($this->teacher, $this->fiqh, $this->ali);
    $recheck = ExamRecheck::query()->sole();
    ($this->answer)($this->owner, $recheck, true);
    $this->fiqh->update(['teacher_id' => $this->colleague->id]);
    app(TeacherAssignments::class)->sync($this->class->fresh(), null);

    ($this->correct)($this->teacher, $recheck, 70)->assertForbidden();
    expect(($this->marksOf)($this->ali, $this->fiqh))->toBe(50);
});

test('the dashboard of the office shows how many requests wait', function () {
    ($this->ask)($this->teacher, $this->fiqh, $this->ali);
    ($this->as)($this->owner)->get(route('admin.rechecks.index'))->assertOk();
    $line = fn (User $user) => collect(app(OfficeTasks::class)->for($user->fresh()))->firstWhere('key', 'rechecks');
    expect($line($this->owner))->toBe(['key' => 'rechecks', 'count' => 1, 'href' => '/admin/rechecks'])
        ->and($line(member($this->tenant, Tenant::ROLE_BRANCH_ADMIN, $this->here['south'])))->toBeNull();
});

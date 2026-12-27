<?php

use App\Models\Exam;
use App\Models\ExamMarkAttempt;
use App\Models\ExamResultAudit;
use App\Models\Result;
use App\Models\SectionSubject;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Academics\TeacherAssignments;
use App\Tenancy\TenantContext;
use Inertia\Testing\AssertableInertia as Page;

/**
 * Class Ula in the north: Fiqh is taught by one teacher and Sarf by another.
 * Ali and Bilal write the exam. The teachers and the owner act through the pages.
 */
beforeEach(function () {
    $this->here = academy();
    $this->tenant = $this->here['tenant'];
    [$this->owner, $this->fiqhTeacher] = [$this->here['owner'], $this->here['teacher']];
    $this->sarfTeacher = member($this->tenant, Tenant::ROLE_STAFF);
    $this->class = classIn($this->here, 'Ula', ['branch_id' => $this->here['north']->id]);
    [$this->fiqh, $this->sarf] = [subjectIn($this->class, 'Fiqh', $this->fiqhTeacher), subjectIn($this->class, 'Sarf', $this->sarfTeacher)];
    foreach ([$this->fiqh, $this->sarf] as $subject) {
        $subject->update(['total_marks' => 100, 'passing_marks' => 40]);
    }
    [$this->ali, $this->bilal] = [studentIn($this->class, 'Ali'), studentIn($this->class, 'Bilal')];
    $this->exam = Exam::create(['class_id' => $this->class->id, 'title' => 'Mid term', 'type' => 'midterm']);

    $this->as = fn (User $user) => openAs($user, $this->tenant);
    $this->enter = fn (User $user, Subject $subject, array $marks, array $more = []) => ($this->as)($user)->post(
        route($user->is($this->owner) ? 'admin.exams.marks.store' : 'teacher.exams.marks.store', $this->exam),
        ['entries' => array_map(fn (array $row): array => ['student_id' => $row[0]->id, 'subject_id' => $subject->id, 'marks' => $row[1], 'absent' => $row[1] === null && ($row[2] ?? false)], $marks), ...$more],
    );
    $this->submit = fn (User $user, Subject $subject) => ($this->as)($user)->post(route('teacher.exams.papers.submit', [$this->exam, $subject]));
    $this->marksOf = fn (Student $student, Subject $subject): ?int => Result::query()->where(['exam_id' => $this->exam->id, 'student_id' => $student->id, 'subject_id' => $subject->id])->value('marks_obtained');
    $this->state = function (User $user, Subject $subject): array {
        $page = ($this->as)($user)->get(route($user->is($this->owner) ? 'admin.exams.show' : 'teacher.exams.show', $this->exam))->assertOk()->viewData('page');

        return collect($page['props']['papers'])->firstWhere('subject_id', $subject->id)['state'];
    };
});

test('marks go through two attempts and are then locked, with both on record', function () {
    expect(($this->state)($this->fiqhTeacher, $this->fiqh)['status'])->toBe('pending');

    // First attempt: create, change and clear as often as needed, then submit.
    ($this->enter)($this->fiqhTeacher, $this->fiqh, [[$this->ali, 50]])->assertSessionHasNoErrors();
    expect(($this->state)($this->fiqhTeacher, $this->fiqh)['status'])->toBe('progress');
    ($this->submit)($this->fiqhTeacher, $this->fiqh)->assertSessionHasErrors(['submit' => '1 students have no mark yet. Enter it or mark the student absent.']);
    ($this->enter)($this->fiqhTeacher, $this->fiqh, [[$this->ali, null], [$this->bilal, 70]])->assertSessionHasNoErrors();
    expect(($this->marksOf)($this->ali, $this->fiqh))->toBeNull();
    ($this->enter)($this->fiqhTeacher, $this->fiqh, [[$this->ali, 55]])->assertSessionHasNoErrors();
    expect(($this->state)($this->fiqhTeacher, $this->fiqh)['status'])->toBe('draft')->and(ExamMarkAttempt::query()->count())->toBe(0);
    ($this->submit)($this->fiqhTeacher, $this->fiqh)->assertSessionHasNoErrors()->assertSessionHas('success', 'Marks submitted. You can correct them and submit once more.');
    expect(($this->state)($this->fiqhTeacher, $this->fiqh)['status'])->toBe('submitted');

    // Second attempt: read, change, clear and enter again, then submit for good.
    ($this->enter)($this->fiqhTeacher, $this->fiqh, [[$this->ali, null]])->assertSessionHasNoErrors();
    expect(($this->state)($this->fiqhTeacher, $this->fiqh)['status'])->toBe('changed');
    ($this->submit)($this->fiqhTeacher, $this->fiqh)->assertSessionHasErrors('submit');
    ($this->enter)($this->fiqhTeacher, $this->fiqh, [[$this->ali, 60]])->assertSessionHasNoErrors();
    ($this->submit)($this->fiqhTeacher, $this->fiqh)->assertSessionHasNoErrors()->assertSessionHas('success', 'Marks submitted. This paper is now locked.');

    $state = ($this->state)($this->fiqhTeacher, $this->fiqh);
    expect([$state['status'], $state['locked'], $state['open']])->toBe(['locked', 2, 0]);
    ($this->enter)($this->fiqhTeacher, $this->fiqh, [[$this->ali, 99]])->assertSessionHasErrors('marks');
    ($this->enter)($this->fiqhTeacher, $this->fiqh, [[$this->ali, null]])->assertSessionHasErrors('marks');
    ($this->submit)($this->fiqhTeacher, $this->fiqh)->assertSessionHasErrors(['submit' => 'These marks are already submitted and locked.']);
    expect(($this->marksOf)($this->ali, $this->fiqh))->toBe(60);

    $attempts = ExamMarkAttempt::query()->where('student_id', $this->ali->id)->orderBy('attempt')->get();
    expect($attempts->pluck('marks_obtained')->all())->toBe([55, 60])
        ->and($attempts->pluck('user_id')->unique()->all())->toBe([$this->fiqhTeacher->id])
        ->and(ExamMarkAttempt::query()->where('student_id', $this->bilal->id)->count())->toBe(2)
        ->and(ExamResultAudit::query()->where('action', 'marks_submitted')->count())->toBe(2);
});

test('a teacher enters, submits and sees only the marks of the own subject', function () {
    ($this->enter)($this->sarfTeacher, $this->sarf, [[$this->ali, 40], [$this->bilal, 41]])->assertSessionHasNoErrors();

    ($this->enter)($this->fiqhTeacher, $this->sarf, [[$this->ali, 90]])->assertForbidden();
    ($this->submit)($this->fiqhTeacher, $this->sarf)->assertForbidden();
    // The older address of the dashboard follows the same rule.
    ($this->as)($this->fiqhTeacher)->post(route('teacher.marks.store'), [
        'exam_id' => $this->exam->id, 'subject_id' => $this->sarf->id, 'class_id' => $this->class->id, 'entries' => [['student_id' => $this->ali->id, 'marks' => 90]],
    ])->assertForbidden();
    expect(($this->marksOf)($this->ali, $this->sarf))->toBe(40);

    ($this->as)($this->fiqhTeacher)->get(route('teacher.exams.show', $this->exam))->assertOk()->assertInertia(fn (Page $page) => $page
        ->has('papers', 1)->where('papers.0.name', 'Fiqh')->where('students.0.marks', [])->where('entry.office', false)->where('history', null));
    expect(($this->as)($this->fiqhTeacher)->get(route('teacher.exams.export', $this->exam))->assertOk()->streamedContent())->toContain('Fiqh')->not->toContain('Sarf');
    ($this->as)($this->fiqhTeacher)->get(route('teacher.exams.marks-sheet.print', [$this->exam, 'subject_id' => $this->sarf->id]))->assertNotFound();
    // The list tells which of the own papers still wait.
    ($this->as)($this->sarfTeacher)->get(route('teacher.exams.index'))->assertOk()->assertInertia(fn (Page $page) => $page
        ->has('exams.data.0.papers', 1)->where('exams.data.0.papers.0.name', 'Sarf')->where('exams.data.0.papers.0.state.status', 'draft'));
});

test('teachers of another class, students and other madrasas cannot reach the marks', function () {
    $stranger = member($this->tenant, Tenant::ROLE_STAFF);
    $entry = ['entries' => [['student_id' => $this->ali->id, 'subject_id' => $this->fiqh->id, 'marks' => 10, 'absent' => false]]];
    ($this->as)($stranger)->post(route('teacher.exams.marks.store', $this->exam), $entry)->assertForbidden();
    ($this->as)($stranger)->post(route('teacher.exams.papers.submit', [$this->exam, $this->fiqh]))->assertForbidden();
    ($this->as)($this->fiqhTeacher)->post(route('admin.exams.papers.reopen', [$this->exam, $this->fiqh]), ['reason' => 'Let me in'])->assertForbidden();
    ($this->as)(member($this->tenant, Tenant::ROLE_STUDENT))->post(route('teacher.exams.marks.store', $this->exam), $entry)->assertForbidden();

    $other = academy('Elsewhere');
    openAs($other['owner'], $other['tenant'])->post(route('admin.exams.marks.store', $this->exam), $entry)->assertNotFound();
    openAs($other['owner'], $other['tenant'])->post(route('admin.exams.papers.reopen', [$this->exam->id, $this->fiqh->id]), ['reason' => 'Not mine'])->assertNotFound();
    expect(Result::query()->withoutGlobalScopes()->count())->toBe(0);
});

test('the teacher named for a section enters its marks, not the one of the subject', function () {
    [$a, $b] = [sectionIn($this->class, 'A'), sectionIn($this->class, 'B')];
    $this->ali->update(['section_id' => $a->id]);
    $this->bilal->update(['section_id' => $b->id]);
    SectionSubject::create(['section_id' => $b->id, 'subject_id' => $this->fiqh->id, 'teacher_id' => $this->sarfTeacher->id]);
    app(TeacherAssignments::class)->sync($this->class->fresh(), null);

    ($this->enter)($this->fiqhTeacher, $this->fiqh, [[$this->bilal, 10]])->assertForbidden();
    ($this->enter)($this->fiqhTeacher, $this->fiqh, [[$this->ali, 65]])->assertSessionHasNoErrors();
    // Each submits the own section.
    ($this->submit)($this->fiqhTeacher, $this->fiqh)->assertSessionHasNoErrors();
    expect(ExamMarkAttempt::query()->pluck('student_id')->all())->toBe([$this->ali->id]);
    ($this->enter)($this->sarfTeacher, $this->fiqh, [[$this->bilal, 45]])->assertSessionHasNoErrors();
    expect(($this->state)($this->owner, $this->fiqh)['sent'])->toBe(1);
});

test('without a teacher for the subject the class teacher enters the marks', function () {
    $lead = member($this->tenant, Tenant::ROLE_STAFF);
    $this->fiqh->update(['teacher_id' => null]);
    $this->class->update(['class_teacher_id' => $lead->id]);
    app(TeacherAssignments::class)->sync($this->class->fresh(), null);

    ($this->enter)($lead, $this->fiqh, [[$this->ali, 77]])->assertSessionHasNoErrors();
    // Sarf has a teacher. The class teacher reads it, but does not change it.
    ($this->enter)($lead, $this->sarf, [[$this->ali, 77]])->assertForbidden();
    ($this->as)($lead)->get(route('teacher.exams.show', $this->exam))->assertInertia(fn (Page $page) => $page->has('papers', 2)
        ->where('papers.1.name', 'Sarf')->where('papers.1.state.mine', false)->where('students.0.locked', [$this->sarf->id]));
});

test('the office changes any mark at any time, and says why once a teacher has submitted it', function () {
    ($this->enter)($this->fiqhTeacher, $this->fiqh, [[$this->ali, 50], [$this->bilal, 60]]);
    ($this->submit)($this->fiqhTeacher, $this->fiqh)->assertSessionHasNoErrors();
    ($this->submit)($this->fiqhTeacher, $this->fiqh)->assertSessionHasNoErrors();
    expect(($this->state)($this->owner, $this->fiqh)['status'])->toBe('locked');

    ($this->enter)($this->owner, $this->fiqh, [[$this->ali, 58]])->assertSessionHasErrors(['reason' => 'Give a reason for changing marks a teacher has submitted.']);
    expect(($this->marksOf)($this->ali, $this->fiqh))->toBe(50);
    ($this->enter)($this->owner, $this->fiqh, [[$this->ali, 58]], ['reason' => 'Question 4 was not counted'])->assertSessionHasNoErrors();
    ($this->enter)($this->owner, $this->fiqh, [[$this->bilal, null]], ['reason' => 'Paper is being checked again'])->assertSessionHasNoErrors();
    // Missing marks of a subject nobody has entered need no reason.
    ($this->enter)($this->owner, $this->sarf, [[$this->ali, 33]])->assertSessionHasNoErrors();
    expect(($this->marksOf)($this->ali, $this->fiqh))->toBe(58)->and(($this->marksOf)($this->bilal, $this->fiqh))->toBeNull();

    $change = ExamResultAudit::query()->where('action', 'mark_changed')->sole();
    expect($change->only(['student_id', 'subject_id', 'exam_id', 'user_id', 'reason']))->toEqual([
        'student_id' => $this->ali->id, 'subject_id' => $this->fiqh->id, 'exam_id' => $this->exam->id, 'user_id' => $this->owner->id, 'reason' => 'Question 4 was not counted',
    ])->and($change->old_value['marks_obtained'])->toBe(50)->and($change->new_value['marks_obtained'])->toBe(58)->and($change->created_at)->not->toBeNull()
        ->and(ExamResultAudit::query()->where('action', 'mark_removed')->sole()->old_value['marks_obtained'])->toBe(60)
        ->and(ExamResultAudit::query()->where('action', 'mark_entered')->count())->toBe(3);

    // The office finds all of it again, for the whole exam and for one mark.
    ($this->as)($this->owner)->get(route('admin.exams.show', [$this->exam, 'history_kind' => 'marks', 'search' => 'Ali', 'history_subject' => $this->fiqh->id]))
        ->assertInertia(fn (Page $page) => $page->has('history.data', 2)->where('history.data.0.old', 50)->where('history.data.0.new', 58)->where('history.data.0.by', $this->owner->name));
    ($this->as)($this->owner)->get(route('admin.exams.show', [$this->exam, 'mark' => "{$this->ali->id}-{$this->fiqh->id}"]))
        ->assertInertia(fn (Page $page) => $page->has('markHistory.attempts', 2)->where('markHistory.attempts.0.marks', 50)->has('markHistory.changes', 2));
    ($this->as)($this->fiqhTeacher)->get(route('teacher.exams.show', [$this->exam, 'mark' => "{$this->ali->id}-{$this->sarf->id}"]))->assertForbidden();
});

test('the office opens a locked paper for one more attempt', function () {
    $reopen = fn (string $reason = 'Two pages were missed') => ($this->as)($this->owner)->post(route('admin.exams.papers.reopen', [$this->exam, $this->fiqh]), ['reason' => $reason]);
    ($this->enter)($this->fiqhTeacher, $this->fiqh, [[$this->ali, 50], [$this->bilal, 60]]);
    ($this->submit)($this->fiqhTeacher, $this->fiqh);
    $reopen()->assertSessionHasErrors(['reason' => 'This paper is not locked.']);
    ($this->submit)($this->fiqhTeacher, $this->fiqh);

    $reopen('no')->assertSessionHasErrors('reason');
    $reopen()->assertSessionHasNoErrors();
    ($this->enter)($this->fiqhTeacher, $this->fiqh, [[$this->ali, 52]])->assertSessionHasNoErrors();
    ($this->submit)($this->fiqhTeacher, $this->fiqh)->assertSessionHas('success', 'Marks submitted. This paper is now locked.');
    ($this->enter)($this->fiqhTeacher, $this->fiqh, [[$this->ali, 53]])->assertSessionHasErrors('marks');

    // Nothing is rewritten: the third attempt stands beside the first two.
    expect(ExamMarkAttempt::query()->where('student_id', $this->ali->id)->orderBy('attempt')->pluck('marks_obtained', 'attempt')->all())->toBe([1 => 50, 2 => 50, 3 => 52])
        ->and(ExamResultAudit::query()->where('action', 'marks_reopened')->sole()->reason)->toBe('Two pages were missed');
});

test('teachers enter nothing after the last day for marks, the office still does', function () {
    $this->exam->update(['marks_due_on' => now()->subDay()->toDateString()]);
    ($this->enter)($this->fiqhTeacher, $this->fiqh, [[$this->ali, 50]])->assertSessionHasErrors('exam');
    ($this->submit)($this->fiqhTeacher, $this->fiqh)->assertSessionHasErrors('exam');
    ($this->as)($this->fiqhTeacher)->get(route('teacher.exams.show', $this->exam))->assertInertia(fn (Page $page) => $page->where('entry.closed', 'late')->where('can.enterMarks', false));
    ($this->enter)($this->owner, $this->fiqh, [[$this->ali, 50]])->assertSessionHasNoErrors();

    $this->exam->update(['marks_due_on' => app(TenantContext::class)->today()->toDateString()]);
    ($this->enter)($this->fiqhTeacher, $this->fiqh, [[$this->bilal, 50]])->assertSessionHasNoErrors();
});

test('a student who joins later gets both attempts while the others keep theirs', function () {
    ($this->enter)($this->fiqhTeacher, $this->fiqh, [[$this->ali, 50], [$this->bilal, 60]]);
    ($this->submit)($this->fiqhTeacher, $this->fiqh);
    $umar = studentIn($this->class, 'Umar');

    ($this->submit)($this->fiqhTeacher, $this->fiqh)->assertSessionHasErrors('submit');
    ($this->enter)($this->fiqhTeacher, $this->fiqh, [[$umar, 70]]);
    ($this->submit)($this->fiqhTeacher, $this->fiqh)->assertSessionHasNoErrors();
    expect(ExamMarkAttempt::query()->selectRaw('student_id, count(*) as total')->groupBy('student_id')->pluck('total', 'student_id')->all())
        ->toEqual([$this->ali->id => 1, $this->bilal->id => 1, $umar->id => 1]);
    // Now it goes in as a whole again.
    ($this->submit)($this->fiqhTeacher, $this->fiqh)->assertSessionHasNoErrors();
    expect(($this->state)($this->fiqhTeacher, $this->fiqh)['status'])->toBe('locked');
});

test('an exam with submitted marks is kept, and its paper cannot be taken out', function () {
    ($this->enter)($this->fiqhTeacher, $this->fiqh, [[$this->ali, 50], [$this->bilal, 60]]);
    ($this->submit)($this->fiqhTeacher, $this->fiqh);
    ($this->enter)($this->owner, $this->fiqh, [[$this->ali, null], [$this->bilal, null]], ['reason' => 'Wrong paper was marked'])->assertSessionHasNoErrors();

    ($this->as)($this->owner)->delete(route('admin.exams.destroy', $this->exam))->assertSessionHasErrors('exam');
    ($this->as)($this->owner)->put(route('admin.exams.date-sheet.update', $this->exam), ['papers' => [['subject_id' => $this->sarf->id, 'total_marks' => 100, 'passing_marks' => 40]]])
        ->assertSessionHasErrors('papers');
    expect(ExamMarkAttempt::query()->count())->toBe(2);
});

test('one finished paper does not make the exam look finished to its teacher', function () {
    ($this->enter)($this->fiqhTeacher, $this->fiqh, [[$this->ali, 55], [$this->bilal, 70]])->assertSessionHasNoErrors();

    ($this->as)($this->fiqhTeacher)->get(route('teacher.exams.show', $this->exam))->assertInertia(fn (Page $page) => $page
        ->has('papers', 1)->where('progress', ['entered' => 2, 'complete' => false]));
    // Who sees every paper counts them on the page.
    ($this->as)($this->owner)->get(route('admin.exams.show', $this->exam))->assertInertia(fn (Page $page) => $page->has('papers', 2)->where('progress', null));

    ($this->enter)($this->sarfTeacher, $this->sarf, [[$this->ali, 40], [$this->bilal, 41]])->assertSessionHasNoErrors();
    ($this->as)($this->fiqhTeacher)->get(route('teacher.exams.show', $this->exam))
        ->assertInertia(fn (Page $page) => $page->where('progress', ['entered' => 4, 'complete' => true]));
});

<?php

use App\Models\AcademicSession;
use App\Models\Exam;
use App\Models\ExamResultAudit;
use App\Models\StudentExamSummary;
use App\Services\Academics\TeacherAssignments;
use Inertia\Testing\AssertableInertia as Page;

/** Class Ula with sections A (Ali, Bilal) and B (Umar), and two subjects. */
beforeEach(function () {
    $this->here = academy();
    $this->class = classIn($this->here, 'Ula');
    [$this->a, $this->b] = [sectionIn($this->class, 'A'), sectionIn($this->class, 'B')];
    [$this->fiqh, $this->sarf] = [subjectIn($this->class, 'Fiqh', $this->here['teacher']), subjectIn($this->class, 'Sarf')];
    foreach ([$this->fiqh, $this->sarf] as $subject) {
        $subject->update(['total_marks' => 100, 'passing_marks' => 40]);
    }
    [$this->ali, $this->bilal, $this->umar] = [studentIn($this->class, 'Ali', $this->a), studentIn($this->class, 'Bilal', $this->a), studentIn($this->class, 'Umar', $this->b)];
    openAs($this->here['owner'], $this->here['tenant']);
    $this->form = fn (array $change = []): array => ['title' => 'Mid term', 'type' => 'midterm', 'academic_session_id' => $this->here['now']->id, 'class_id' => $this->class->id, ...$change];
    $this->marks = fn (Exam $exam, array $rows, array $more = []) => $this->post(route('admin.exams.marks.store', $exam), ['entries' => array_map(
        fn (array $row): array => ['student_id' => $row[0]->id, 'subject_id' => $row[1]->id, 'marks' => $row[2], 'absent' => false], $rows), ...$more]);
});

test('an exam belongs to a session and can be for some sections only', function () {
    $this->post(route('admin.exams.store'), ($this->form)(['section_ids' => [$this->a->id], 'marks_due_on' => '2026-05-20']))->assertSessionHasNoErrors();
    $exam = Exam::query()->sole();
    expect([$exam->academic_session_id, $exam->academic_year, $exam->sectionIds(), $exam->marks_due_on->toDateString()])
        ->toBe([$this->here['now']->id, $this->here['now']->name, [$this->a->id], '2026-05-20']);

    $this->get(route('admin.exams.show', $exam))->assertInertia(fn (Page $page) => $page->has('students', 2)->where('exam.sections.0.name', 'A')->where('exam.academicSessionId', $this->here['now']->id));
    $this->get(route('admin.exams.index', ['session_id' => $this->here['now']->id]))->assertInertia(fn (Page $page) => $page->has('exams.data', 1)->where('exams.data.0.progress.expected', 4));
    $this->get(route('admin.exams.index', ['session_id' => $this->here['next']->id]))->assertInertia(fn (Page $page) => $page->has('exams.data', 0));
    ($this->marks)($exam, [[$this->umar, $this->fiqh, 50]])->assertForbidden();

    // Its date sheet is for the parents of section A.
    $exam->update(['datesheet_announced_at' => now(), 'exam_date' => now()->addDay()]);
    expect(Exam::comingFor($this->ali->fresh(), now()->toDateString()))->not->toBe([])->and(Exam::comingFor($this->umar->fresh(), now()->toDateString()))->toBe([]);

    // Given to both, it is for the class again.
    $this->patch(route('admin.exams.update', $exam), [...($this->form)(), 'section_ids' => [$this->a->id, $this->b->id]])->assertSessionHasNoErrors();
    expect($exam->fresh()->sectionIds())->toBeNull();
    $this->delete(route('admin.sections.destroy', $this->a));
    expect($this->a->fresh())->not->toBeNull();
});

test('sections and sessions of others are refused', function () {
    $other = classIn($this->here, 'Sania');
    $foreign = sectionIn($other, 'C');
    $this->post(route('admin.exams.store'), ($this->form)(['section_ids' => [$foreign->id]]))->assertSessionHasErrors('section_ids');
    $elsewhere = academy('Elsewhere');
    $session = $elsewhere['now']->id;
    openAs($this->here['owner'], $this->here['tenant'])->post(route('admin.exams.store'), ($this->form)(['academic_session_id' => $session]))->assertSessionHasErrors('academic_session_id');
    reopen($this->here);
    expect(Exam::query()->count())->toBe(0);
});

test('a session with exams is renamed there too and cannot be deleted', function () {
    $this->post(route('admin.exams.store'), ($this->form)());
    $session = AcademicSession::query()->findOrFail($this->here['now']->id);
    expect(Exam::query()->sole()->academicSession->is($session))->toBeTrue();
    // Older callers send the name alone; it finds its session.
    $this->post(route('admin.exams.store'), ['title' => 'Test', 'type' => 'test', 'class_id' => $this->class->id, 'academic_year' => $session->name])->assertSessionHasNoErrors();
    expect(Exam::query()->latest('id')->first()->academic_session_id)->toBe($session->id);
});

test('incomplete results are published only on purpose, and shown as incomplete', function () {
    $this->post(route('admin.exams.store'), ($this->form)());
    $exam = Exam::query()->sole();
    ($this->marks)($exam, [[$this->ali, $this->fiqh, 80], [$this->ali, $this->sarf, 70], [$this->bilal, $this->fiqh, 90], [$this->umar, $this->fiqh, 60], [$this->umar, $this->sarf, 60]])->assertSessionHasNoErrors();

    $this->post(route('admin.exams.publish', $exam))->assertSessionHasErrors('exam');
    $this->post(route('admin.exams.publish', $exam), ['incomplete' => true])->assertSessionHasErrors('reason');
    expect($exam->fresh()->is_published)->toBeFalse();
    $this->post(route('admin.exams.publish', $exam), ['incomplete' => true, 'reason' => 'Bilal writes Sarf next week'])->assertSessionHasNoErrors();

    $of = fn ($student) => StudentExamSummary::query()->where('student_id', $student->id)->sole();
    expect([$of($this->bilal)->missing_subjects, $of($this->bilal)->grade, $of($this->bilal)->position, $of($this->bilal)->passed])->toBe([[$this->sarf->id], null, null, false])
        ->and([$of($this->ali)->position, $of($this->ali)->missing_subjects])->toBe([1, null])
        ->and(ExamResultAudit::query()->where('action', 'publish')->sole()->reason)->toBe('Bilal writes Sarf next week');
    $this->get(route('admin.exams.show', $exam))->assertInertia(fn (Page $page) => $page
        ->where('papers.0.state.status', 'published')->where('analysis.incomplete', 1)->where('analysis.passed', 2)->has('sections', 2)
        ->where('sections.0.name', 'A')->where('sections.0.students', 2)->where('sections.0.passed', 1)->where('sections.0.incomplete', 1)
        ->where('sections.1.passed', 1)->where('sections.1.average', 60));

    // Part of the marks is no percentage of the exam, in the download either.
    expect($this->get(route('admin.exams.export', $exam))->assertOk()->streamedContent())
        ->toContain(',90,200,,,Incomplete,')->toContain(',150,200,75.00,');

    // The missing mark completes the result.
    ($this->marks)($exam, [[$this->bilal, $this->sarf, 90]], ['reason' => 'Wrote it today'])->assertSessionHasNoErrors();
    expect([$of($this->bilal)->missing_subjects, $of($this->bilal)->position, $of($this->bilal)->passed])->toBe([null, 1, true]);
});

test('a teacher of one section does not find an exam of another in any list', function () {
    // The teacher has section B only.
    $this->fiqh->update(['teacher_id' => null]);
    $teacher = member($this->here['tenant'], 'staff');
    $this->b->update(['teacher_id' => $teacher->id]);
    app(TeacherAssignments::class)->sync($this->class->fresh(), null);
    $this->post(route('admin.exams.store'), ($this->form)(['title' => 'Only A', 'section_ids' => [$this->a->id], 'exam_date' => now()->addDay()->toDateString()]))->assertSessionHasNoErrors();
    $this->post(route('admin.exams.store'), ($this->form)(['title' => 'Only B', 'section_ids' => [$this->b->id], 'exam_date' => now()->addDay()->toDateString()]))->assertSessionHasNoErrors();
    $this->post(route('admin.exams.store'), ($this->form)(['title' => 'Everyone', 'exam_date' => now()->addDay()->toDateString()]))->assertSessionHasNoErrors();

    openAs($teacher, $this->here['tenant']);
    $titles = fn (string $address, string $prop): array => collect(data_get($this->get($address)->assertOk()->viewData('page')['props'], $prop))->pluck('title')->sort()->values()->all();
    expect($titles(route('teacher.exams.index'), 'exams.data'))->toBe(['Everyone', 'Only B'])
        ->and($titles(route('staff.dashboard'), 'exams'))->toBe(['Everyone', 'Only B'])
        ->and($titles(route('teacher.classes.show', [$this->class, 'view' => 'exams']), 'exams'))->toBe(['Everyone', 'Only B']);
});

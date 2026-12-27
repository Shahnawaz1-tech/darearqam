<?php

use App\Models\Exam;
use App\Models\ExamSubject;
use App\Models\Result;
use App\Models\SectionSubject;
use App\Models\StudentExamSummary;
use App\Models\Subject;
use Inertia\Testing\AssertableInertia as Page;

/** Fiqh is for the whole class, Balagha for section A only. Ali is in A, Umar in B. */
beforeEach(function () {
    $here = academy();
    $this->class = classIn($here, 'Ula');
    [$this->a, $this->b] = [sectionIn($this->class, 'A'), sectionIn($this->class, 'B')];
    $subject = fn (string $name): Subject => Subject::create(['class_id' => $this->class->id, 'name' => $name, 'is_active' => true, 'total_marks' => 100, 'passing_marks' => 40]);
    [$this->fiqh, $this->balagha] = [$subject('Fiqh'), $subject('Balagha')];
    $this->limit = SectionSubject::create(['section_id' => $this->a->id, 'subject_id' => $this->balagha->id, 'is_limit' => true]);
    [$this->ali, $this->umar] = [studentIn($this->class, 'Ali', $this->a), studentIn($this->class, 'Umar', $this->b)];
    $this->exam = Exam::create(['class_id' => $this->class->id, 'title' => 'Mid term', 'type' => 'midterm']);
    $this->marks = fn (array $rows, array $more = []) => $this->post(route('admin.exams.marks.store', $this->exam), ['entries' => array_map(
        fn (array $row): array => ['student_id' => $row[0]->id, 'subject_id' => $row[1]->id, 'marks' => $row[2], 'absent' => false], $rows), ...$more]);
    $this->summary = fn ($student) => StudentExamSummary::query()->where('student_id', $student->id)->sole();
    $this->card = fn ($student) => $this->get(route('admin.documents.result-cards.print', [$this->exam, $student]))->assertOk()->assertSee('Fiqh');
    openAs($here['owner'], $here['tenant']);
});

test('a student is not asked for the paper of another section, and is not failed for it', function () {
    ($this->marks)([[$this->ali, $this->fiqh, 80], [$this->umar, $this->fiqh, 90]])->assertSessionHasNoErrors();
    ($this->marks)([[$this->umar, $this->balagha, 50]])->assertSessionHasErrors(['marks' => 'Balagha is not taught in the section of this student.']);

    $skips = fn (Page $page) => $page->where('students.0.name', 'Ali')->where('students.0.skips', [])->where('students.1.skips', [$this->balagha->id])
        ->has('readiness.incomplete', 1)->where('readiness.incomplete.0.name', 'Ali')->where('readiness.complete', 1);
    $this->get(route('admin.exams.show', $this->exam))->assertOk()->assertInertia($skips);
    $this->get(route('admin.exams.index'))->assertInertia(fn (Page $page) => $page
        ->where('exams.data.0.progress.expected', 3)->where('exams.data.0.progress.entered', 2)->where('exams.data.0.progress.complete', false));
    // Ali still owes Balagha.
    $this->post(route('admin.exams.publish', $this->exam))->assertSessionHasErrors('exam');

    ($this->marks)([[$this->ali, $this->balagha, 60]])->assertSessionHasNoErrors();
    $this->get(route('admin.exams.index'))->assertInertia(fn (Page $page) => $page->where('exams.data.0.progress.complete', true));
    $this->post(route('admin.exams.publish', $this->exam))->assertSessionHasNoErrors();

    [$ali, $umar] = [($this->summary)($this->ali), ($this->summary)($this->umar)];
    expect([$ali->total_marks, $ali->obtained_marks, $ali->passed, $ali->position])->toBe([200, 140, true, 2])
        ->and([$umar->total_marks, $umar->obtained_marks, $umar->passed, $umar->position])->toBe([100, 90, true, 1]);
    ($this->card)($this->umar)->assertDontSee('Balagha');
    ($this->card)($this->ali)->assertSee('Balagha');
    $csv = $this->get(route('admin.exams.report-card', [$this->exam, $this->umar]))->assertOk()->streamedContent();
    expect($csv)->toContain('Fiqh,90,100')->not->toContain('Balagha');
    // The sheet of the class says out of how many, where it is not all of them.
    $this->get(route('admin.exams.result-sheet.print', $this->exam))->assertOk()->assertSee('<b>90</b><small> / 100</small>', false)->assertSee('<b>140</b></td>', false);
});

test('published results stay as they were when sections learn other subjects or a student moves', function () {
    ($this->marks)([[$this->ali, $this->fiqh, 80], [$this->ali, $this->balagha, 60], [$this->umar, $this->fiqh, 90]])->assertSessionHasNoErrors();
    $this->post(route('admin.exams.publish', $this->exam))->assertSessionHasNoErrors();
    expect(ExamSubject::query()->where('subject_id', $this->balagha->id)->sole()->section_ids)->toBe([$this->a->id])
        ->and(ExamSubject::query()->where('subject_id', $this->fiqh->id)->sole()->section_ids)->toBeNull();

    // Next year everybody learns Balagha, and Umar sits in section A.
    $this->limit->delete();
    $this->umar->update(['section_id' => $this->a->id]);
    $this->ali->update(['section_id' => $this->b->id]);
    ($this->marks)([[$this->umar, $this->fiqh, 70]], ['reason' => 'Counted again'])->assertSessionHasNoErrors();

    [$ali, $umar] = [($this->summary)($this->ali), ($this->summary)($this->umar)];
    expect([$ali->total_marks, $ali->obtained_marks, $ali->passed])->toBe([200, 140, true])
        ->and([$umar->total_marks, $umar->obtained_marks, $umar->passed])->toBe([100, 70, true]);
    ($this->card)($this->umar)->assertDontSee('Balagha');

    // Taken back, the exam follows the classes of today again.
    $this->post(route('admin.exams.unpublish', $this->exam), ['reason' => 'More marks to come'])->assertSessionHasNoErrors();
    $this->post(route('admin.exams.publish', $this->exam))->assertSessionHasErrors('exam');
});

test('a mark given before the subject was limited still counts, and can be cleared', function () {
    $this->limit->update(['is_limit' => false]);
    ($this->marks)([[$this->umar, $this->fiqh, 90], [$this->umar, $this->balagha, 20]])->assertSessionHasNoErrors();
    $this->limit->update(['is_limit' => true]);

    $this->get(route('admin.exams.show', $this->exam))->assertInertia(fn (Page $page) => $page->where('students.1.skips', []));
    ($this->marks)([[$this->umar, $this->balagha, null]])->assertSessionHasNoErrors();
    expect(Result::query()->where('subject_id', $this->balagha->id)->count())->toBe(0);
    $this->get(route('admin.exams.show', $this->exam))->assertInertia(fn (Page $page) => $page->where('students.1.skips', [$this->balagha->id]));
});

test('the empty marks sheet of a paper names only those who write it', function () {
    $sheet = fn (Subject $subject) => $this->get(route('admin.exams.marks-sheet.print', ['exam' => $this->exam, 'subject_id' => $subject->id]))->assertOk();
    $sheet($this->balagha)->assertSee('Ali')->assertDontSee('Umar');
    $sheet($this->fiqh)->assertSee('Ali')->assertSee('Umar');
});

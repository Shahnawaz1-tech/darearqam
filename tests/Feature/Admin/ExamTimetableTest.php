<?php

use App\Models\Exam;
use App\Models\ExamSubject;
use App\Models\SectionSubject;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\TimetableSlot;
use Inertia\Testing\AssertableInertia as Page;

beforeEach(function () {
    $this->here = academy();
    $this->tenant = $this->here['tenant'];
    $this->owner = $this->here['owner'];
    $this->class = classIn($this->here, 'Ula');
    $subject = fn (string $name, $class): Subject => Subject::create(['class_id' => $class->id, 'name' => $name, 'is_active' => true, 'total_marks' => 100, 'passing_marks' => 40]);
    $this->subject = $subject;
    [$this->fiqh, $this->sarf] = [$subject('Fiqh', $this->class), $subject('Sarf', $this->class)];
    $this->exam = Exam::create(['class_id' => $this->class->id, 'title' => 'Mid term', 'type' => 'midterm']);
    $this->day = now()->addDays(10)->toDateString();
    $this->paper = fn (Subject $subject, array $change = []): array => [
        'exam_id' => $this->exam->id, 'subject_id' => $subject->id, 'date' => $this->day, 'time' => '09:00', 'ends_at' => '11:00', 'hall' => 'Hall 1', ...$change,
    ];
});

test('papers are put on the timetable, moved and taken off without losing the paper', function () {
    openAs($this->owner, $this->tenant)->post(route('admin.exam-timetable.store'), ($this->paper)($this->fiqh, ['supervisor_id' => $this->here['teacher']->id]))->assertSessionHasNoErrors();
    $paper = ExamSubject::query()->where('subject_id', $this->fiqh->id)->sole();
    expect($this->exam->fresh()->exam_date->toDateString())->toBe($this->day);

    $this->get(route('admin.exam-timetable.index'))->assertOk()->assertInertia(fn (Page $page) => $page->component('exams/timetable')->has('papers.data', 1)
        ->where('papers.data.0.supervisor', $this->here['teacher']->name)->where('papers.data.0.ends_at', '11:00')
        ->where('exams.0.waiting', [['id' => $this->sarf->id, 'name' => 'Sarf']]));
    // The teacher finds the duty beside the own lessons.
    openAs($this->here['teacher'], $this->tenant)->get('/teacher/timetable')->assertInertia(fn (Page $page) => $page->has('duties', 1)->where('duties.0.subject', 'Fiqh'));

    openAs($this->owner, $this->tenant)->patch(route('admin.exam-timetable.update', $paper), ($this->paper)($this->fiqh, ['time' => '12:00', 'ends_at' => '11:00']))->assertSessionHasErrors('ends_at');
    $this->patch(route('admin.exam-timetable.update', $paper), ($this->paper)($this->fiqh, ['time' => '12:00', 'ends_at' => '14:00']))->assertSessionHasNoErrors();
    $this->delete(route('admin.exam-timetable.destroy', $paper))->assertSessionHas('success');
    expect($paper->fresh()->date)->toBeNull()->and($paper->fresh()->total_marks)->toBe(100);
});

test('a class writes one paper at a time, unless other sections learn the subject', function () {
    openAs($this->owner, $this->tenant)->post(route('admin.exam-timetable.store'), ($this->paper)($this->fiqh))->assertSessionHasNoErrors();
    $this->post(route('admin.exam-timetable.store'), ($this->paper)($this->sarf, ['time' => '10:00', 'ends_at' => '12:00']))->assertSessionHasErrors('time');
    expect(ExamSubject::query()->whereNotNull('date')->count())->toBe(1);

    [$a, $b] = [sectionIn($this->class, 'A'), sectionIn($this->class, 'B')];
    owned($this->tenant, SectionSubject::class, ['section_id' => $a->id, 'subject_id' => $this->fiqh->id, 'is_limit' => true]);
    owned($this->tenant, SectionSubject::class, ['section_id' => $b->id, 'subject_id' => $this->sarf->id, 'is_limit' => true]);
    $this->post(route('admin.exam-timetable.store'), ($this->paper)($this->sarf, ['time' => '10:00', 'ends_at' => '12:00']))->assertSessionHasNoErrors();
});

test('a teacher watches one hall at a time', function () {
    $second = classIn($this->here, 'Sania');
    $nahw = ($this->subject)('Nahw', $second);
    $other = Exam::create(['class_id' => $second->id, 'title' => 'Mid term', 'type' => 'midterm']);
    $watch = ['supervisor_id' => $this->here['teacher']->id];
    openAs($this->owner, $this->tenant)->post(route('admin.exam-timetable.store'), ($this->paper)($this->fiqh, $watch))->assertSessionHasNoErrors();
    $this->post(route('admin.exam-timetable.store'), ($this->paper)($nahw, ['exam_id' => $other->id, 'hall' => 'Hall 2', ...$watch]))->assertSessionHasErrors('supervisor_id');
    $this->post(route('admin.exam-timetable.store'), ($this->paper)($nahw, ['exam_id' => $other->id, ...$watch]))->assertSessionHasNoErrors();
});

test('families see the papers of their section once the office shows them', function () {
    [$a, $b] = [sectionIn($this->class, 'A'), sectionIn($this->class, 'B')];
    owned($this->tenant, SectionSubject::class, ['section_id' => $a->id, 'subject_id' => $this->sarf->id, 'is_limit' => true]);
    $login = member($this->tenant, Tenant::ROLE_STUDENT);
    Student::create(['name' => 'Bilal', 'gender' => 'male', 'status' => 'active', 'class_id' => $this->class->id, 'section_id' => $b->id, 'user_id' => $login->id]);
    openAs($this->owner, $this->tenant)->post(route('admin.exam-timetable.store'), ($this->paper)($this->fiqh));
    $this->post(route('admin.exam-timetable.store'), ($this->paper)($this->sarf, ['time' => '12:00', 'ends_at' => '13:00']))->assertSessionHasNoErrors();

    openAs($login, $this->tenant)->get('/student/dashboard')->assertInertia(fn (Page $page) => $page->has('upcomingExams', 0));
    openAs($this->owner, $this->tenant)->post(route('admin.exams.announce', $this->exam), ['announce' => true])->assertSessionHasNoErrors();
    openAs($login, $this->tenant)->get('/student/dashboard')->assertInertia(fn (Page $page) => $page->has('upcomingExams', 1)
        ->where('upcomingExams.0.subject', 'Fiqh')->where('upcomingExams.0.endsAt', '11:00'));
});

test('the exam timetable keeps to the madrasa, the branch and the office', function () {
    openAs($this->owner, $this->tenant)->post(route('admin.exam-timetable.store'), ($this->paper)($this->fiqh))->assertSessionHasNoErrors();
    $paper = ExamSubject::query()->whereNotNull('date')->sole();
    // The class has no branch, so a branch admin neither sees nor moves its papers.
    openAs($this->here['northAdmin'], $this->tenant)->get(route('admin.exam-timetable.index'))->assertOk()->assertInertia(fn (Page $page) => $page->has('papers.data', 0)->has('exams', 0));
    $this->patch(route('admin.exam-timetable.update', $paper), ($this->paper)($this->fiqh))->assertForbidden();
    openAs($this->here['teacher'], $this->tenant)->get(route('admin.exam-timetable.index'))->assertForbidden();

    $other = academy('Other');
    openAs($other['owner'], $other['tenant'])->patch(route('admin.exam-timetable.update', $paper->id), ($this->paper)($this->fiqh))->assertNotFound();
    $this->delete(route('admin.exam-timetable.destroy', $paper->id))->assertNotFound();
    $this->post(route('admin.exam-timetable.store'), ($this->paper)($this->fiqh))->assertSessionHasErrors('exam_id');
});

test('a lesson is for a section that learns the subject, and next year does not disturb this one', function () {
    [$a, $b] = [sectionIn($this->class, 'A'), sectionIn($this->class, 'B')];
    owned($this->tenant, SectionSubject::class, ['section_id' => $a->id, 'subject_id' => $this->sarf->id, 'is_limit' => true]);
    $lesson = ['class_id' => $this->class->id, 'section_id' => $a->id, 'subject_id' => $this->sarf->id, 'teacher_id' => $this->here['teacher']->id, 'weekdays' => [1], 'starts_at' => '08:00', 'ends_at' => '08:40'];
    openAs($this->owner, $this->tenant)->post(route('admin.timetable.store'), [...$lesson, 'section_id' => $b->id])->assertSessionHasErrors('section_id');
    $this->post(route('admin.timetable.store'), $lesson)->assertSessionHasNoErrors();

    $next = classIn($this->here, 'Ula', ['academic_session_id' => $this->here['next']->id]);
    $same = classIn($this->here, 'Salisa');
    $slot = fn ($class): array => [...$lesson, 'class_id' => $class->id, 'section_id' => null, 'subject_id' => ($this->subject)('Hadith', $class)->id];
    $this->post(route('admin.timetable.store'), $slot($same))->assertSessionHasErrors('teacher_id');
    $this->post(route('admin.timetable.store'), $slot($next))->assertSessionHasNoErrors();
    expect(TimetableSlot::query()->count())->toBe(2);
});

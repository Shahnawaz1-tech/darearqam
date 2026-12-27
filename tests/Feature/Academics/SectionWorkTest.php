<?php

use App\Models\ClassDiary;
use App\Models\Homework;
use App\Models\SectionSubject;
use App\Models\Subject;
use App\Models\TeacherAssignment;
use App\Models\Tenant;
use App\Services\Academics\TeacherAssignments;
use App\Support\ClassAccess;
use App\Support\StudentAccess;
use Inertia\Testing\AssertableInertia as Page;

/*
 * A class with two sections. "Sarf" is for section A only, and the teacher of
 * the madrasa has section A and nothing else.
 */
beforeEach(function () {
    $this->here = academy();
    $this->tenant = $this->here['tenant'];
    $this->owner = $this->here['owner'];
    $this->teacher = $this->here['teacher'];
    $this->class = classIn($this->here, 'Ula');
    $this->a = sectionIn($this->class, 'A', ['teacher_id' => $this->teacher->id]);
    $this->b = sectionIn($this->class, 'B');
    $this->nahw = Subject::create(['class_id' => $this->class->id, 'name' => 'Nahw', 'is_active' => true, 'total_marks' => 100, 'passing_marks' => 40]);
    $this->sarf = Subject::create(['class_id' => $this->class->id, 'name' => 'Sarf', 'is_active' => true, 'total_marks' => 100, 'passing_marks' => 40]);
    owned($this->tenant, SectionSubject::class, ['section_id' => $this->a->id, 'subject_id' => $this->sarf->id, 'is_limit' => true]);
    app(TeacherAssignments::class)->sync($this->class, $this->owner);

    $login = fn (): array => ['user_id' => member($this->tenant, Tenant::ROLE_STUDENT)->id];
    $this->ali = studentIn($this->class, 'Ali', $this->a, $login());
    $this->bilal = studentIn($this->class, 'Bilal', $this->b, $login());
    $this->subjectForm = fn (array $change = []): array => [
        'class_id' => $this->class->id, 'class_ids' => [$this->class->id], 'name' => 'Fiqh', 'is_active' => true, 'total_marks' => 100, 'passing_marks' => 40, ...$change,
    ];
});

test('a student sees the subjects of the own section only, with the teacher of that section', function () {
    $this->nahw->update(['teacher_id' => $this->here['southTeacher']->id]);
    owned($this->tenant, SectionSubject::class, ['section_id' => $this->a->id, 'subject_id' => $this->nahw->id, 'teacher_id' => $this->teacher->id]);

    openAs($this->ali->user, $this->tenant)->get('/student/courses')->assertInertia(fn (Page $page) => $page->has('subjects', 2)
        ->where('subjects.0.name', 'Nahw')->where('subjects.0.teacher', $this->teacher->name)->where('subjects.1.name', 'Sarf'));
    openAs($this->bilal->user, $this->tenant)->get('/student/courses')->assertInertia(fn (Page $page) => $page->has('subjects', 1)
        ->where('subjects.0.name', 'Nahw')->where('subjects.0.teacher', $this->here['southTeacher']->name));
});

test('the office gives a subject to some sections, each with its own teacher', function () {
    openAs($this->owner, $this->tenant)->post(route('admin.subjects.store'), ($this->subjectForm)([
        'section_ids' => [$this->b->id], 'section_teachers' => [['section_id' => $this->b->id, 'teacher_id' => $this->teacher->id]],
    ]))->assertSessionHasNoErrors();
    $fiqh = Subject::query()->where('name', 'Fiqh')->sole();
    expect(Subject::sectionsByClass([$this->class->id])[$this->class->id][$fiqh->id])->toBe([$this->b->id])
        ->and(SectionSubject::query()->where('subject_id', $fiqh->id)->sole()->teacher_id)->toBe($this->teacher->id);

    // For the whole class again.
    $this->patch(route('admin.subjects.update', $fiqh), ($this->subjectForm)(['section_ids' => [], 'section_teachers' => []]))->assertSessionHasNoErrors();
    expect(Subject::sectionsByClass([$this->class->id])[$this->class->id])->not->toHaveKey($fiqh->id);
});

test('sections of another class or madrasa are refused for a subject', function () {
    $other = academy('Other');
    $foreign = sectionIn(classIn($other, 'Foreign'), 'A');
    openAs($this->owner, $this->tenant)->post(route('admin.subjects.store'), ($this->subjectForm)(['section_ids' => [$foreign->id]]))->assertSessionHasErrors();
    reopen($this->here);
    $elsewhere = sectionIn(classIn($this->here, 'Sania'), 'A');
    openAs($this->owner, $this->tenant)->post(route('admin.subjects.store'), ($this->subjectForm)(['section_ids' => [$elsewhere->id]]))->assertSessionHasErrors();
    expect(Subject::query()->where('name', 'Fiqh')->exists())->toBeFalse();
});

test('a section teacher meets only the own section, everywhere', function () {
    openAs($this->teacher, $this->tenant);
    expect(app(StudentAccess::class)->scopeStudents($this->teacher)->pluck('name')->all())->toBe(['Ali'])
        ->and(app(ClassAccess::class)->sectionLimits($this->teacher))->toBe([$this->class->id => [$this->a->id]]);

    $this->get('/teacher/classes')->assertInertia(fn (Page $page) => $page->has('classes', 1)->where('classes.0.sections', ['A']));
    $this->get("/teacher/classes/{$this->class->id}")->assertInertia(fn (Page $page) => $page->has('students', 1)->where('students.0.name', 'Ali'));
    $this->get('/teacher/subjects')->assertInertia(fn (Page $page) => $page->has('subjects.data', 2)->where('subjects.data.0.student_count', 1)->where('subjects.data.0.sections', ['A']));
    $this->get("/teacher/subjects/{$this->nahw->id}/students")->assertInertia(fn (Page $page) => $page->has('students.data', 1)->where('students.data.0.name', 'Ali'));
});

test('homework of a section stays with its teacher, its students and its author', function () {
    $work = ['class_id' => $this->class->id, 'subject_id' => $this->nahw->id, 'title' => 'Page 12', 'due_date' => now()->addDays(3)->toDateString()];
    openAs($this->teacher, $this->tenant)->post('/teacher/homework', $work)->assertSessionHasErrors('section_id');
    $this->post('/teacher/homework', [...$work, 'section_id' => $this->b->id])->assertSessionHasErrors('section_id');
    $this->post('/teacher/homework', [...$work, 'section_id' => $this->a->id])->assertSessionHasNoErrors();
    $mine = Homework::query()->sole();

    // The office sets work for B, and for a subject that B does not learn.
    openAs($this->owner, $this->tenant)->post('/admin/homework', [...$work, 'section_id' => $this->b->id, 'subject_id' => $this->sarf->id])->assertSessionHasErrors('subject_id');
    $this->post('/admin/homework', [...$work, 'section_id' => $this->b->id, 'title' => 'For B'])->assertSessionHasNoErrors();
    $this->post('/admin/homework', [...$work, 'title' => 'For all'])->assertSessionHasNoErrors();
    [$theirs, $shared] = [Homework::query()->where('title', 'For B')->sole(), Homework::query()->where('title', 'For all')->sole()];

    openAs($this->teacher, $this->tenant)->get('/teacher/homework')->assertInertia(fn (Page $page) => $page->has('homework.data', 2));
    $this->get("/teacher/homework/{$theirs->id}")->assertForbidden();
    // They may check what the office set for everyone, not rewrite or delete it.
    $this->get("/teacher/homework/{$shared->id}")->assertOk()->assertInertia(fn (Page $page) => $page->where('homework.canChange', false));
    $this->delete("/teacher/homework/{$shared->id}")->assertForbidden();
    $this->patch("/teacher/homework/{$shared->id}", $work)->assertForbidden();
    $this->delete("/teacher/homework/{$mine->id}")->assertSessionHas('success');

    openAs($this->ali->user, $this->tenant)->get('/student/homework')->assertInertia(fn (Page $page) => $page->has('homework', 1)->where('homework.0.title', 'For all'));
});

test('the diary holds one entry for each lesson, and a section reads its own', function () {
    $lesson = ['class_id' => $this->class->id, 'section_id' => $this->a->id, 'subject_id' => $this->nahw->id, 'date' => now()->toDateString(), 'classwork' => 'Exercise 3'];
    openAs($this->teacher, $this->tenant)->post('/teacher/class-diary', [...$lesson, 'section_id' => null])->assertSessionHasErrors('section_id');
    $this->post('/teacher/class-diary', [...$lesson, 'section_id' => $this->b->id])->assertSessionHasErrors('section_id');
    $this->post('/teacher/class-diary', $lesson)->assertSessionHasNoErrors();
    $this->post('/teacher/class-diary', $lesson)->assertSessionHasErrors('date');
    $this->post('/teacher/class-diary', [...$lesson, 'subject_id' => $this->sarf->id])->assertSessionHasNoErrors();
    $this->post('/teacher/class-diary', [...$lesson, 'classwork' => ' '])->assertSessionHasErrors();
    expect(ClassDiary::query()->count())->toBe(2);

    openAs($this->ali->user, $this->tenant)->get('/student/class-diary')->assertInertia(fn (Page $page) => $page->has('diary', 2)
        ->where('diary.0.classwork', 'Exercise 3')->where('diary.1.subject', 'Nahw'));
    openAs($this->bilal->user, $this->tenant)->get('/student/class-diary')->assertInertia(fn (Page $page) => $page->has('diary', 0));
    openAs($this->owner, $this->tenant)->get('/admin/class-diary?subject_id='.$this->sarf->id)->assertInertia(fn (Page $page) => $page->has('entries.data', 1)->where('entries.data.0.section', 'A'));
});

test('one teacher gets several classes, sections and subjects in one step', function () {
    $second = classIn($this->here, 'Sania');
    $fiqh = Subject::create(['class_id' => $second->id, 'name' => 'Fiqh', 'is_active' => true, 'total_marks' => 100, 'passing_marks' => 40]);
    $new = $this->here['southTeacher'];
    $places = [
        ['class_id' => $this->class->id, 'section_ids' => [$this->a->id], 'subject_ids' => [$this->nahw->id, $this->sarf->id]],
        ['class_id' => $second->id, 'section_ids' => [], 'subject_ids' => [$fiqh->id]],
    ];
    $form = ['role' => 'subject_teacher', 'user_id' => $new->id, 'places' => $places];

    openAs($this->owner, $this->tenant)->post(route('admin.teacher-assignments.assign'), $form)->assertSessionHasNoErrors()->assertSessionHas('success', 'Teacher assigned in 3 places.');
    expect($fiqh->fresh()->teacher_id)->toBe($new->id)->and($this->nahw->fresh()->teacher_id)->toBeNull()
        ->and(SectionSubject::query()->where('section_id', $this->a->id)->pluck('teacher_id')->unique()->all())->toBe([$new->id])
        ->and(TeacherAssignment::query()->whereNull('ended_on')->where('user_id', $new->id)->where('role', 'subject_teacher')->count())->toBe(3);

    // Twice the same is refused, and work that somebody has is not taken in silence.
    $this->post(route('admin.teacher-assignments.assign'), $form)->assertSessionHasErrors('places');
    $this->post(route('admin.teacher-assignments.assign'), [...$form, 'user_id' => $this->teacher->id])->assertSessionHasErrors('replace');
    expect($fiqh->fresh()->teacher_id)->toBe($new->id);
    $this->post(route('admin.teacher-assignments.assign'), [...$form, 'user_id' => $this->teacher->id, 'replace' => true])->assertSessionHasNoErrors();
    expect($fiqh->fresh()->teacher_id)->toBe($this->teacher->id);
});

test('nobody assigns across madrasas, branches or without the right', function () {
    $other = academy('Other');
    $foreign = classIn($other, 'Foreign');
    reopen($this->here);
    $place = fn ($class): array => ['role' => 'class_teacher', 'user_id' => $this->teacher->id, 'places' => [['class_id' => $class->id]]];

    openAs($this->owner, $this->tenant)->post(route('admin.teacher-assignments.assign'), $place($foreign))->assertSessionHasErrors('places.0.class_id');
    $this->post(route('admin.teacher-assignments.assign'), [...$place($this->class), 'user_id' => $other['teacher']->id])->assertSessionHasErrors('user_id');
    $north = classIn($this->here, 'North', ['branch_id' => $this->here['north']->id]);
    $this->post(route('admin.teacher-assignments.assign'), [...$place($north), 'user_id' => $this->here['southTeacher']->id])->assertSessionHasErrors('user_id');
    openAs($this->teacher, $this->tenant)->post(route('admin.teacher-assignments.assign'), $place($this->class))->assertForbidden();
    openAs($this->here['northAdmin'], $this->tenant)->post(route('admin.teacher-assignments.assign'), $place($north))->assertForbidden();
    expect($north->fresh()->class_teacher_id)->toBeNull()->and($foreign->fresh()->class_teacher_id ?? null)->toBeNull();
});

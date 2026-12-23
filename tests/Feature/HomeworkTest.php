<?php

use App\Models\Branch;
use App\Models\Homework;
use App\Models\HomeworkSubmission;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentSection;
use App\Models\Subject;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('private');
    $this->travelTo(CarbonImmutable::parse('2026-12-23 12:00', 'Asia/Karachi'));
    $this->madrasa = Tenant::create(['name' => 'Homework Madrasa']);
    $this->owner = member($this->madrasa, Tenant::ROLE_OWNER);
    $this->teacher = member($this->madrasa, Tenant::ROLE_STAFF);
    $class = fn (string $name): MadrasaClass => owned($this->madrasa, MadrasaClass::class, ['name' => $name, 'type' => 'dars_e_nizami', 'session' => '1448', 'is_active' => true]);
    [$this->class, $this->otherClass] = [$class('Ula'), $class('Sania')];
    $this->subject = owned($this->madrasa, Subject::class, ['name' => 'Nahw', 'class_id' => $this->class->id, 'is_active' => true]);
    DB::table('teacher_class')->insert(['tenant_id' => $this->madrasa->id, 'user_id' => $this->teacher->id, 'class_id' => $this->class->id]);
    $this->studentUser = member($this->madrasa, Tenant::ROLE_STUDENT);
    $this->student = owned($this->madrasa, Student::class, ['name' => 'Bilal', 'status' => 'active', 'class_id' => $this->class->id, 'user_id' => $this->studentUser->id]);
    $this->form = [
        'class_id' => $this->class->id, 'subject_id' => $this->subject->id, 'title' => 'Learn page 12',
        'description' => 'Write the examples', 'due_date' => '2026-12-24', 'total_marks' => 10,
    ];
});

test('a teacher gives homework, the student sends it, and the teacher checks it', function () {
    openAs($this->teacher, $this->madrasa)
        ->post('/teacher/homework', [...$this->form, 'attachment' => UploadedFile::fake()->create('page.pdf', 20, 'application/pdf')])
        ->assertSessionHasNoErrors()->assertSessionHas('success');
    $homework = Homework::withoutGlobalScopes()->firstOrFail();

    // The last day ends at midnight in the madrasa, not in UTC.
    expect($homework->due_at->toDateTimeString())->toBe('2026-12-24 18:59:59')
        ->and($homework->created_by)->toBe($this->teacher->id);
    Storage::disk('private')->assertExists($homework->attachment_path);

    openAs($this->studentUser, $this->madrasa)->get('/student/homework')->assertInertia(fn (Assert $page) => $page
        ->where('homework.0.title', 'Learn page 12')->where('homework.0.course', 'Nahw')
        ->where('homework.0.dueAt', '2026-12-24')->where('homework.0.overdue', false)
        ->where('kpis.dueHomework', 1));
    $this->get("/student/homework/{$homework->id}/attachment")->assertOk();
    $this->post("/student/homework/{$homework->id}/submit", ['text' => 'Done'])->assertSessionHasNoErrors();

    openAs($this->teacher, $this->madrasa)->get('/teacher/homework')->assertInertia(fn (Assert $page) => $page
        ->component('homework/index')->where('homework.data.0.waiting', 1)->where('homework.data.0.students', 1));
    $this->get("/teacher/homework/{$homework->id}")->assertInertia(fn (Assert $page) => $page
        ->component('homework/show')->where('students.0.status', 'submitted')->where('students.0.text', 'Done'));
    $this->get("/teacher/homework/{$homework->id}/attachment")->assertOk();
    $this->put("/teacher/homework/{$homework->id}/students", ['students' => [
        ['id' => $this->student->id, 'checked' => true, 'marks' => 8, 'feedback' => 'Good'],
    ]])->assertSessionHasNoErrors();

    openAs($this->studentUser, $this->madrasa)->get('/student/homework')->assertInertia(fn (Assert $page) => $page
        ->where('homework.0.status', 'graded')->where('homework.0.marks', 8)->where('homework.0.totalMarks', 10)
        ->where('homework.0.feedback', 'Good')->where('kpis.dueHomework', 0));
    $this->post("/student/homework/{$homework->id}/submit", ['text' => 'Again'])->assertForbidden();
});

test('work done on paper can be checked and unchecked', function () {
    $homework = owned($this->madrasa, Homework::class, ['class_id' => $this->class->id, 'title' => 'Read aloud']);
    $check = fn (bool $checked) => openAs($this->teacher, $this->madrasa)
        ->put("/teacher/homework/{$homework->id}/students", ['students' => [['id' => $this->student->id, 'checked' => $checked]]])
        ->assertSessionHasNoErrors();

    $check(true);
    expect(HomeworkSubmission::withoutGlobalScopes()->sole()->status)->toBe('graded');
    $check(false);
    expect(HomeworkSubmission::withoutGlobalScopes()->count())->toBe(0);

    // Unchecking work the student sent keeps what they sent.
    owned($this->madrasa, HomeworkSubmission::class, ['homework_id' => $homework->id, 'student_id' => $this->student->id, 'status' => 'graded', 'text' => 'My work', 'submitted_at' => now()]);
    $check(false);
    expect(HomeworkSubmission::withoutGlobalScopes()->sole())->status->toBe('submitted')->text->toBe('My work');
});

test('marks stay within the total, and the total within the marks given', function () {
    $homework = owned($this->madrasa, Homework::class, ['class_id' => $this->class->id, 'title' => 'Test', 'total_marks' => 10]);
    $mark = fn (mixed $marks) => ['students' => [['id' => $this->student->id, 'checked' => true, 'marks' => $marks]]];

    openAs($this->owner, $this->madrasa)->put("/admin/homework/{$homework->id}/students", $mark(11))->assertSessionHasErrors('students.0.marks');
    $this->put("/admin/homework/{$homework->id}/students", $mark(9))->assertSessionHasNoErrors();
    $this->patch("/admin/homework/{$homework->id}", ['title' => 'Test', 'total_marks' => 5])->assertSessionHasErrors('total_marks');
    $this->patch("/admin/homework/{$homework->id}", ['title' => 'Test', 'total_marks' => null])->assertSessionHasErrors('total_marks');
    $this->patch("/admin/homework/{$homework->id}", ['title' => 'New name', 'total_marks' => 20])->assertSessionHasNoErrors();
    expect($homework->fresh()->title)->toBe('New name');

    $without = owned($this->madrasa, Homework::class, ['class_id' => $this->class->id, 'title' => 'No marks']);
    $this->put("/admin/homework/{$without->id}/students", $mark(5))->assertSessionHasErrors('students.0.marks');
});

test('homework is deleted with its file, but not once work has been sent', function () {
    openAs($this->teacher, $this->madrasa)->post('/teacher/homework', [...$this->form, 'attachment' => UploadedFile::fake()->create('a.pdf', 5, 'application/pdf')]);
    $homework = Homework::withoutGlobalScopes()->firstOrFail();
    $first = $homework->attachment_path;

    $this->patch("/teacher/homework/{$homework->id}", [...$this->form, 'attachment' => UploadedFile::fake()->create('b.pdf', 5, 'application/pdf')])->assertSessionHasNoErrors();
    $second = $homework->fresh()->attachment_path;
    Storage::disk('private')->assertMissing($first)->assertExists($second);

    $work = owned($this->madrasa, HomeworkSubmission::class, ['homework_id' => $homework->id, 'student_id' => $this->student->id, 'status' => 'submitted', 'submitted_at' => now()]);
    $this->delete("/teacher/homework/{$homework->id}")->assertSessionHasErrors('message');
    expect(Homework::withoutGlobalScopes()->count())->toBe(1);

    $work->delete();
    $this->delete("/teacher/homework/{$homework->id}")->assertSessionHas('success');
    expect(Homework::withoutGlobalScopes()->count())->toBe(0);
    Storage::disk('private')->assertMissing($second);
});

test('bad homework is refused', function (array $change, string $field) {
    openAs($this->teacher, $this->madrasa)->post('/teacher/homework', [...$this->form, ...$change])->assertSessionHasErrors($field);
    expect(Homework::withoutGlobalScopes()->count())->toBe(0);
})->with([
    'no title' => [['title' => ''], 'title'],
    'date in the past' => [['due_date' => '2026-12-22'], 'due_date'],
    'a program instead of a document' => [fn () => ['attachment' => UploadedFile::fake()->create('run.exe', 5, 'application/x-msdownload')], 'attachment'],
]);

test('a teacher reaches only the classes given to them', function () {
    $homework = owned($this->madrasa, Homework::class, ['class_id' => $this->otherClass->id, 'title' => 'Not mine']);
    $student = owned($this->madrasa, Student::class, ['name' => 'Hamza', 'status' => 'active', 'class_id' => $this->otherClass->id]);
    $mine = owned($this->madrasa, Homework::class, ['class_id' => $this->class->id, 'title' => 'Mine']);
    $check = ['students' => [['id' => $student->id, 'checked' => true]]];

    openAs($this->teacher, $this->madrasa)->get('/teacher/homework')->assertInertia(fn (Assert $page) => $page
        ->has('homework.data', 1)->has('classes', 1)->where('classes.0.subjects.0.name', 'Nahw'));
    $this->post('/teacher/homework', [...$this->form, 'class_id' => $this->otherClass->id])->assertSessionHasErrors('class_id');
    $this->get("/teacher/homework/{$homework->id}")->assertForbidden();
    $this->patch("/teacher/homework/{$homework->id}", ['title' => 'Changed'])->assertForbidden();
    $this->delete("/teacher/homework/{$homework->id}")->assertForbidden();
    $this->put("/teacher/homework/{$homework->id}/students", $check)->assertForbidden();
    // A student of another class cannot be marked through a homework of mine.
    $this->put("/teacher/homework/{$mine->id}/students", $check)->assertForbidden();
    $this->get('/admin/homework')->assertForbidden();

    foreach ([Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT, Tenant::ROLE_ACCOUNTANT, Tenant::ROLE_COMPUTER_OPERATOR] as $role) {
        openAs(member($this->madrasa, $role), $this->madrasa)->get("/teacher/homework/{$mine->id}")->assertForbidden();
        $this->get('/admin/homework')->assertForbidden();
    }
    expect(HomeworkSubmission::withoutGlobalScopes()->count())->toBe(0);
});

test('homework of another madrasa or branch cannot be reached', function () {
    $other = Tenant::create(['name' => 'Other Madrasa']);
    $class = owned($other, MadrasaClass::class, ['name' => 'Secret', 'type' => 'dars_e_nizami', 'session' => '1448', 'is_active' => true]);
    $subject = owned($other, Subject::class, ['name' => 'Fiqh', 'class_id' => $class->id, 'is_active' => true]);
    $foreign = owned($other, Homework::class, ['class_id' => $class->id, 'title' => 'Secret']);
    $foreignStudent = owned($other, Student::class, ['name' => 'Stranger', 'status' => 'active', 'class_id' => $class->id]);
    $mine = owned($this->madrasa, Homework::class, ['class_id' => $this->class->id, 'title' => 'Mine']);

    openAs($this->owner, $this->madrasa)->get('/admin/homework')->assertInertia(fn (Assert $page) => $page->has('homework.data', 1));
    $this->get("/admin/homework/{$foreign->id}")->assertNotFound();
    $this->patch("/admin/homework/{$foreign->id}", ['title' => 'Changed'])->assertNotFound();
    $this->delete("/admin/homework/{$foreign->id}")->assertNotFound();
    $this->post('/admin/homework', [...$this->form, 'class_id' => $class->id])->assertSessionHasErrors('class_id');
    $this->post('/admin/homework', [...$this->form, 'subject_id' => $subject->id])->assertSessionHasErrors('subject_id');
    $this->put("/admin/homework/{$mine->id}/students", ['students' => [['id' => $foreignStudent->id, 'checked' => true]]])->assertForbidden();

    $city = Branch::query()->create(['tenant_id' => $this->madrasa->id, 'name' => 'City']);
    openAs(member($this->madrasa, Tenant::ROLE_BRANCH_ADMIN, $city), $this->madrasa)
        ->get('/admin/homework')->assertInertia(fn (Assert $page) => $page->has('homework.data', 0)->has('classes', 0));
    $this->get("/admin/homework/{$mine->id}")->assertForbidden();
    $this->post('/admin/homework', $this->form)->assertSessionHasErrors('class_id');
});

test('homework for one section stays in that section', function () {
    [$a, $b] = [
        owned($this->madrasa, StudentSection::class, ['name' => 'A', 'class_id' => $this->class->id, 'is_active' => true]),
        owned($this->madrasa, StudentSection::class, ['name' => 'B', 'class_id' => $this->class->id, 'is_active' => true]),
    ];
    $this->student->forceFill(['section_id' => $a->id])->saveQuietly();
    openAs($this->teacher, $this->madrasa)->post('/teacher/homework', [...$this->form, 'section_id' => $b->id])->assertSessionHasNoErrors();
    $homework = Homework::withoutGlobalScopes()->firstOrFail();
    $this->get("/teacher/homework/{$homework->id}")->assertInertia(fn (Assert $page) => $page->has('students', 0));

    openAs($this->studentUser, $this->madrasa)->get('/student/homework')->assertInertia(fn (Assert $page) => $page->has('homework', 0));
    $this->post("/student/homework/{$homework->id}/submit", ['text' => 'Mine'])->assertNotFound();
});

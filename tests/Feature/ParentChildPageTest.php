<?php

use App\Models\HifzLog;
use App\Models\Homework;
use App\Models\HomeworkSubmission;
use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\StudentRemark;
use App\Models\StudentSection;
use App\Models\Subject;
use App\Models\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('private');
    // Tuesday 10 March 2026, 08:10 in Karachi.
    $this->here = attendanceMadrasa();
    $this->madrasa = $this->here['tenant'];
    [$this->child, $this->classmate] = $this->here['students'];
    $this->father = member($this->madrasa, Tenant::ROLE_PARENT);
    $this->link = fn (Student $student) => owned($this->madrasa, StudentGuardian::class, ['student_id' => $student->id, 'user_id' => $this->father->id, 'name' => 'Father', 'relationship' => 'father']);
    ($this->link)($this->child);
    $this->give = fn (string $title, array $more = []): Homework => owned($this->madrasa, Homework::class, [
        'class_id' => $this->here['class']->id, 'title' => $title, 'due_at' => '2026-03-12 18:59:59', 'created_at' => now(), ...$more,
    ]);
    $this->open = fn (?Student $student = null, string $query = '') => openAs($this->father, $this->madrasa)->get('/parent/children/'.($student ?? $this->child)->id.$query);
});

test('a parent follows the homework of the child and reads what the teacher wrote', function () {
    $subject = owned($this->madrasa, Subject::class, ['name' => 'Nahw', 'class_id' => $this->here['class']->id, 'is_active' => true]);
    $green = owned($this->madrasa, StudentSection::class, ['name' => 'Green', 'class_id' => $this->here['class']->id, 'is_active' => true]);
    $checked = ($this->give)('Checked work', ['subject_id' => $subject->id, 'total_marks' => 10, 'created_at' => now()->subDays(5)]);
    ($this->give)('Late work', ['due_at' => '2026-03-08 18:59:59', 'created_at' => now()->subDay()]);
    ($this->give)('Open work', ['description' => 'Learn page 12']);
    ($this->give)('Of another section', ['section_id' => $green->id]);
    ($this->give)('Of another class', ['class_id' => $this->here['other']->id]);
    foreach ([[$this->child, 8, 'Well done'], [$this->classmate, 3, 'NOT_FOR_THIS_PARENT']] as [$student, $marks, $note]) {
        owned($this->madrasa, HomeworkSubmission::class, ['homework_id' => $checked->id, 'student_id' => $student->id, 'status' => 'graded', 'marks' => $marks, 'feedback' => $note]);
    }

    ($this->open)()->assertOk()->assertDontSee('NOT_FOR_THIS_PARENT')->assertInertia(fn (Assert $page) => $page->has('homework', 3)
        ->where('homework.0.title', 'Open work')->where('homework.0.details', 'Learn page 12')->where('homework.0.status', 'pending')
        ->where('homework.0.overdue', false)->where('homework.0.due', '2026-03-12')->where('homework.0.file', null)
        // The address of the office page is not sent.
        ->missing('homework.0.url')
        ->where('homework.1.title', 'Late work')->where('homework.1.overdue', true)
        ->where('homework.2.status', 'graded')->where('homework.2.marks', 8)->where('homework.2.total', 10)
        ->where('homework.2.feedback', 'Well done')->where('homework.2.subject', 'Nahw'));
});

test('the file of a homework opens for the parents of that class and for nobody else', function () {
    $path = UploadedFile::fake()->create('page.pdf', 20, 'application/pdf')->store("tenants/{$this->madrasa->id}/homework", 'private');
    $work = ($this->give)('With a file', ['attachment_path' => $path]);
    $foreign = ($this->give)('Other class', ['attachment_path' => $path, 'class_id' => $this->here['other']->id]);
    $file = fn (Student $student, Homework $homework): string => "/parent/children/{$student->id}/homework/{$homework->id}/attachment";

    ($this->open)()->assertInertia(fn (Assert $page) => $page->where('homework.0.file', $file($this->child, $work)));
    $this->get($file($this->child, $work))->assertOk();
    // Not the homework of another class, and not through a child of somebody else.
    $this->get($file($this->child, $foreign))->assertNotFound();
    $this->get($file($this->classmate, $work))->assertNotFound();
    $this->get($file($this->here['stranger'], $foreign))->assertNotFound();

    foreach ([$this->here['teacher'], member($this->madrasa, Tenant::ROLE_STUDENT)] as $other) {
        openAs($other, $this->madrasa)->get($file($this->child, $work))->assertForbidden();
    }
    $elsewhere = Tenant::create(['name' => 'Elsewhere']);
    openAs(member($elsewhere, Tenant::ROLE_PARENT), $elsewhere)->get($file($this->child, $work))->assertNotFound();

    // The link to the child was taken away.
    StudentGuardian::withoutGlobalScopes()->where('student_id', $this->child->id)->delete();
    openAs($this->father, $this->madrasa)->get($file($this->child, $work))->assertNotFound();
});

test('the tab of the address is opened, and an unknown one is the overview', function () {
    foreach (['' => 'overview', '?view=fees' => 'fees', '?view=studies' => 'studies', '?view=office' => 'overview', '?view[]=fees' => 'overview'] as $query => $view) {
        ($this->open)(null, $query)->assertOk()->assertInertia(fn (Assert $page) => $page->component('parent/child')->where('view', $view));
    }
    ($this->open)($this->classmate, '?view=fees')->assertNotFound();
});

test('a parent sees which para and pages were heard, and the grade', function () {
    owned($this->madrasa, HifzLog::class, [
        'student_id' => $this->child->id, 'date' => '2026-03-10', 'type' => 'sabaq', 'status' => 'completed',
        'from_ref' => 'p12', 'to_ref' => 'p13', 'para' => 1, 'page_from' => 12, 'page_to' => 13, 'grade' => 'excellent',
    ]);

    ($this->open)()->assertInertia(fn (Assert $page) => $page->has('hifz', 1)
        ->where('hifz.0.para', 1)->where('hifz.0.page_from', 12)->where('hifz.0.page_to', 13)->where('hifz.0.grade', 'excellent'));
});

test('attendance of the child is listed day by day, the newest first', function () {
    attended($this->child, '2026-03-09', 'absent');
    attended($this->child, '2026-03-10', 'present', 'morning', ['check_in' => '08:01:00']);
    attended($this->classmate, '2026-03-10', 'late');

    ($this->open)()->assertInertia(fn (Assert $page) => $page->has('attendance', 2)
        ->where('attendance.0.date', '2026-03-10')->where('attendance.0.status', 'present')->where('attendance.0.check_in', '08:01')
        ->where('attendance.1.status', 'absent'));
});

test('a parent goes from child to child, and each page holds that child only', function () {
    ($this->link)($this->here['stranger']);
    $this->child->update(['admission_number' => 'DEA-1448-001', 'admission_date' => '2026-01-05']);
    owned($this->madrasa, Subject::class, ['name' => 'Nahw', 'class_id' => $this->here['class']->id, 'is_active' => true, 'total_marks' => 100, 'passing_marks' => 40]);
    owned($this->madrasa, Subject::class, ['name' => 'Sarf', 'class_id' => $this->here['other']->id, 'is_active' => true, 'total_marks' => 100, 'passing_marks' => 40]);
    owned($this->madrasa, StudentRemark::class, ['student_id' => $this->child->id, 'teacher_id' => $this->here['teacher']->id, 'category' => 'praise', 'body' => 'ABOUT_THE_FIRST', 'date' => '2026-03-09']);
    $ids = collect([$this->child, $this->here['stranger']])->sortBy('name')->pluck('id')->all();

    ($this->open)(null, '?view=timetable')->assertOk()->assertInertia(fn (Assert $page) => $page->where('view', 'timetable')
        // Both children, and nobody else's.
        ->has('children', 2)->where('children.0.id', $ids[0])->where('children.1.id', $ids[1])
        ->where('admission.number', 'DEA-1448-001')->where('admission.date', '2026-01-05')
        ->has('subjects', 1)->where('subjects.0.name', 'Nahw')->has('remarks', 1));
    ($this->open)($this->here['stranger'])->assertOk()->assertDontSee('ABOUT_THE_FIRST')->assertInertia(fn (Assert $page) => $page
        ->where('child.id', $this->here['stranger']->id)->has('subjects', 1)->where('subjects.0.name', 'Sarf')->has('remarks', 0));
    // A child of another family stays closed.
    ($this->open)($this->classmate)->assertNotFound();
});

test('a student reads the own remarks, and only those', function () {
    $login = member($this->madrasa, Tenant::ROLE_STUDENT);
    $this->child->update(['user_id' => $login->id]);
    foreach ([[$this->child, 'Good reading'], [$this->classmate, 'NOT_FOR_THIS_STUDENT']] as [$student, $body]) {
        owned($this->madrasa, StudentRemark::class, ['student_id' => $student->id, 'teacher_id' => $this->here['teacher']->id, 'category' => 'praise', 'body' => $body, 'date' => '2026-03-09']);
    }
    openAs($login, $this->madrasa)->get('/student/remarks')->assertOk()->assertDontSee('NOT_FOR_THIS_STUDENT')
        ->assertInertia(fn (Assert $page) => $page->where('section', 'remarks')->has('remarks', 1)->where('remarks.0.body', 'Good reading'));
    openAs($this->father, $this->madrasa)->get('/student/remarks')->assertForbidden();
});

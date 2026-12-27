<?php

use App\Models\Branch;
use App\Models\Exam;
use App\Models\Homework;
use App\Models\HomeworkSubmission;
use App\Models\MadrasaClass;
use App\Models\Result;
use App\Models\Student;
use App\Models\StudentSection;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\TimetableSlot;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    // Tuesday 10 March 2026, 08:10 in Karachi. The teacher has "Ula", not "Sania".
    $this->here = attendanceMadrasa();
    $this->madrasa = $this->here['tenant'];
    $this->class = $this->here['class'];
    [$this->ahmad, $this->bilal, $this->umar] = $this->here['students'];
    $this->subject = fn (string $name, array $more = []) => owned($this->madrasa, Subject::class, ['name' => $name, 'class_id' => $this->class->id, 'total_marks' => 100, 'passing_marks' => 40, 'is_active' => true, ...$more]);
    $this->exam = fn (string $title, array $more = []) => owned($this->madrasa, Exam::class, ['class_id' => $this->class->id, 'title' => $title, 'type' => 'test', 'exam_date' => '2026-03-01', 'session' => '2026', 'is_published' => true, ...$more]);
    $this->mark = fn (Exam $exam, Student $student, Subject $subject, int $marks, bool $absent = false) => owned($this->madrasa, Result::class, ['exam_id' => $exam->id, 'student_id' => $student->id, 'subject_id' => $subject->id, 'marks_obtained' => $marks, 'is_absent' => $absent]);
    openAs($this->here['teacher'], $this->madrasa);
});

test('my classes lists only the open classes of the teacher, with what they teach there', function () {
    ($this->subject)('Sarf', ['teacher_id' => $this->here['teacher']->id]);
    $nahw = ($this->subject)('Nahw');
    ($this->subject)('Fiqh');
    foreach ([2, 3] as $weekday) {
        owned($this->madrasa, TimetableSlot::class, ['class_id' => $this->class->id, 'subject_id' => $nahw->id, 'teacher_id' => $this->here['teacher']->id, 'weekday' => $weekday, 'starts_at' => '08:00', 'ends_at' => '08:45']);
    }
    owned($this->madrasa, StudentSection::class, ['class_id' => $this->class->id, 'name' => 'Alif', 'is_active' => true]);
    $closed = owned($this->madrasa, MadrasaClass::class, ['name' => 'Closed', 'type' => 'general', 'session' => '2025', 'is_active' => false]);
    DB::table('teacher_class')->insert(['tenant_id' => $this->madrasa->id, 'user_id' => $this->here['teacher']->id, 'class_id' => $closed->id]);
    $this->class->forceFill(['class_teacher_id' => $this->here['teacher']->id])->saveQuietly();
    attended($this->ahmad, '2026-03-10', 'present');

    $this->get(route('teacher.classes.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('teacher/classes')->has('classes', 1)
        ->where('date', '2026-03-10')
        ->where('classes.0.name', 'Ula')->where('classes.0.studentCount', 3)->where('classes.0.isClassTeacher', true)
        ->where('classes.0.sections', ['Alif'])->where('classes.0.subjects', ['Nahw', 'Sarf'])->where('classes.0.weekLessons', 2)
        ->where('classes.0.today.0.marked', 1)->where('classes.0.today.1.marked', 0));
});

test('the page of a class holds that class only, one list at a time', function () {
    attended($this->ahmad, '2026-03-09', 'present');
    attended($this->ahmad, '2026-03-10', 'absent');
    // Longer ago than 30 days.
    attended($this->bilal, '2026-01-05', 'absent');
    $nahw = ($this->subject)('Nahw');
    owned($this->madrasa, TimetableSlot::class, ['class_id' => $this->class->id, 'subject_id' => $nahw->id, 'weekday' => 2, 'starts_at' => '08:00', 'ends_at' => '08:45']);
    owned($this->madrasa, TimetableSlot::class, ['class_id' => $this->here['other']->id, 'weekday' => 2, 'starts_at' => '09:00', 'ends_at' => '09:45']);
    $work = owned($this->madrasa, Homework::class, ['class_id' => $this->class->id, 'title' => 'Learn the rules', 'due_at' => '2026-03-12 18:59:59']);
    owned($this->madrasa, Homework::class, ['class_id' => $this->here['other']->id, 'title' => 'Of Sania']);
    foreach ([[$this->ahmad, 'submitted'], [$this->bilal, 'graded'], [$this->umar, 'pending']] as [$student, $status]) {
        owned($this->madrasa, HomeworkSubmission::class, ['homework_id' => $work->id, 'student_id' => $student->id, 'status' => $status]);
    }
    ($this->exam)('Monthly', ['exam_date' => '2026-03-01']);
    ($this->exam)('Held', ['exam_date' => '2026-03-08', 'is_published' => false]);
    ($this->exam)('Yearly', ['exam_date' => '2026-04-01', 'is_published' => false]);
    ($this->exam)('Dropped', ['cancelled_at' => now()]);
    ($this->exam)('Of Sania', ['class_id' => $this->here['other']->id]);
    $open = fn (?string $view = null) => $this->get(route('teacher.classes.show', ['class' => $this->class->id, 'view' => $view]))->assertOk();

    $open()->assertInertia(fn (Assert $page) => $page->component('teacher/class')->where('view', 'students')
        ->where('class.name', 'Ula')->where('class.attendance', 50)->where('class.toCheck', 1)
        ->has('students', 3)->where('students.0.name', 'Ahmad')->where('students.0.attendance', 50)->where('students.0.absent', 1)
        ->where('students.1.name', 'Bilal')->where('students.1.attendance', null)->where('students.1.absent', 0)
        ->where('timetable', null)->where('homework', null)->where('exams', null));
    $open('timetable')->assertInertia(fn (Assert $page) => $page->where('students', null)->has('timetable', 1)->where('timetable.0.subject', 'Nahw'));
    $open('homework')->assertInertia(fn (Assert $page) => $page->has('homework', 1)->where('homework.0.title', 'Learn the rules')
        ->where('homework.0.waiting', 1)->where('homework.0.handedIn', 2)->where('homework.0.dueAt', '2026-03-12')->where('homework.0.isPast', false));
    $open('exams')->assertInertia(fn (Assert $page) => $page->has('exams', 3)
        ->where('exams', fn ($exams) => collect($exams)->pluck('state', 'title')->all() === ['Yearly' => 'coming', 'Held' => 'waiting', 'Monthly' => 'published']));
    // Anything else in the address opens the first list.
    $open('fees')->assertInertia(fn (Assert $page) => $page->where('view', 'students'));
});

test('nobody opens a class that is not theirs', function () {
    $elsewhere = attendanceMadrasa('Elsewhere');
    openAs($this->here['teacher'], $this->madrasa);

    foreach ([$this->here['other']->id, $elsewhere['class']->id, 999999] as $id) {
        $this->get(route('teacher.classes.show', $id))->assertNotFound();
    }
    foreach ([Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT, Tenant::ROLE_ACCOUNTANT, Tenant::ROLE_COMPUTER_OPERATOR] as $role) {
        openAs(member($this->madrasa, $role), $this->madrasa);
        foreach ([route('teacher.classes.index'), route('teacher.classes.show', $this->class->id), route('teacher.performance'), route('teacher.notices')] as $page) {
            $this->get($page)->assertForbidden();
        }
    }
});

test('a teacher of one branch sees neither classes nor students of another', function () {
    [$own, $other] = [owned($this->madrasa, Branch::class, ['name' => 'Own', 'is_active' => true]), owned($this->madrasa, Branch::class, ['name' => 'Other', 'is_active' => true])];
    $teacher = member($this->madrasa, Tenant::ROLE_STAFF, $own);
    $this->class->forceFill(['branch_id' => $own->id])->saveQuietly();
    $this->here['other']->forceFill(['branch_id' => $other->id])->saveQuietly();
    $this->ahmad->forceFill(['branch_id' => $own->id])->saveQuietly();
    $this->bilal->forceFill(['branch_id' => $other->id])->saveQuietly();
    foreach ([$this->class, $this->here['other']] as $class) {
        DB::table('teacher_class')->insert(['tenant_id' => $this->madrasa->id, 'user_id' => $teacher->id, 'class_id' => $class->id]);
    }
    $exam = ($this->exam)('Monthly');
    $nahw = ($this->subject)('Nahw');
    ($this->mark)($exam, $this->ahmad, $nahw, 50);
    ($this->mark)($exam, $this->bilal, $nahw, 90);

    openAs($teacher, $this->madrasa);
    $this->get(route('teacher.classes.index'))->assertInertia(fn (Assert $page) => $page->has('classes', 1)->where('classes.0.name', 'Ula')->where('classes.0.studentCount', 1));
    $this->get(route('teacher.classes.show', $this->class->id))->assertInertia(fn (Assert $page) => $page->has('students', 1)->where('students.0.name', 'Ahmad'));
    $this->get(route('teacher.classes.show', $this->here['other']->id))->assertNotFound();
    $this->get(route('teacher.performance'))->assertInertia(fn (Assert $page) => $page->has('best', 1)->where('best.0.name', 'Ahmad')->where('subjects.0.average', 50));
});

test('best students and averages wait until the result is published', function () {
    $nahw = ($this->subject)('Nahw');
    $exam = ($this->exam)('Monthly', ['is_published' => false]);
    ($this->mark)($exam, $this->ahmad, $nahw, 80);
    ($this->mark)($exam, $this->bilal, $nahw, 60);

    $this->get(route('teacher.performance'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('teacher/performance')->has('exams', 0)->has('best', 0)->has('subjects', 0));

    $exam->forceFill(['is_published' => true])->saveQuietly();
    $this->get(route('teacher.performance'))->assertInertia(fn (Assert $page) => $page
        ->where('best.0.name', 'Ahmad')->where('best.0.percent', 80)
        ->where('subjects.0.name', 'Nahw')->where('subjects.0.average', 70));
});

test('marks are told per subject, out of what each paper was, for the chosen class and exam', function () {
    $nahw = ($this->subject)('Nahw', ['teacher_id' => $this->here['teacher']->id]);
    $sarf = ($this->subject)('Sarf');
    $first = ($this->exam)('First', ['exam_date' => '2026-02-01']);
    $second = ($this->exam)('Second');
    // The second exam was out of 50, with 25 to pass.
    DB::table('exam_subjects')->insert(['tenant_id' => $this->madrasa->id, 'exam_id' => $second->id, 'subject_id' => $nahw->id, 'subject' => 'Nahw', 'total_marks' => 50, 'passing_marks' => 25]);
    ($this->mark)($first, $this->ahmad, $nahw, 30);
    ($this->mark)($first, $this->ahmad, $sarf, 90);
    ($this->mark)($second, $this->ahmad, $nahw, 40);
    ($this->mark)($second, $this->bilal, $nahw, 20);
    // Absent: no mark to count.
    ($this->mark)($second, $this->umar, $nahw, 0, true);
    $foreign = ($this->exam)('Of Sania', ['class_id' => $this->here['other']->id]);
    ($this->mark)($foreign, $this->here['stranger'], $sarf, 100);
    ($this->mark)(($this->exam)('Dropped', ['cancelled_at' => now()]), $this->ahmad, $sarf, 1);
    $open = fn (array $query = []) => $this->get(route('teacher.performance', $query))->assertOk();

    $open()->assertInertia(fn (Assert $page) => $page->has('exams', 2)->has('classes', 1)->has('subjects', 2)
        ->where('subjects.0.name', 'Nahw')->where('subjects.0.isMine', true)->where('subjects.0.average', 50)
        ->where('subjects.0.highest', 80)->where('subjects.0.lowest', 30)->where('subjects.0.passed', 1)->where('subjects.0.marks', 3)
        ->where('subjects.1.name', 'Sarf')->where('subjects.1.isMine', false)->where('subjects.1.average', 90));
    $open(['class_id' => $this->class->id, 'exam_id' => $second->id])->assertInertia(fn (Assert $page) => $page->has('subjects', 1)
        ->where('subjects.0.average', 60)->where('subjects.0.passed', 1)->where('subjects.0.marks', 2)
        ->where('best.0.name', 'Ahmad')->where('best.0.percent', 80)->where('filters.exam_id', (string) $second->id));
    // Another teacher's class or exam in the address shows nothing of theirs.
    $open(['class_id' => $this->here['other']->id, 'exam_id' => $foreign->id])->assertInertia(fn (Assert $page) => $page
        ->where('filters', ['class_id' => '', 'exam_id' => ''])->where('best', fn ($best) => collect($best)->doesntContain('name', 'Zaid')));
});

test('announcements come in pages, the newest first', function () {
    foreach (range(1, 17) as $number) {
        DB::table('notices')->insert(['tenant_id' => $this->madrasa->id, 'title' => "Notice {$number}", 'body' => 'Text', 'type' => 'general', 'audience' => 'all', 'is_published' => true, 'published_at' => sprintf('2026-02-%02d', $number)]);
    }

    $this->get(route('teacher.notices'))->assertInertia(fn (Assert $page) => $page->has('notices.data', 15)->where('notices.data.0.title', 'Notice 17')->where('notices.data.0.body', 'Text')->where('notices.data.0.isNew', false));
    $this->get(route('teacher.notices', ['page' => 2]))->assertInertia(fn (Assert $page) => $page->has('notices.data', 2)->where('notices.data.1.title', 'Notice 1'));
});

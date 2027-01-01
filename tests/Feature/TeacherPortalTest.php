<?php

use App\Models\HifzLog;
use App\Models\Notice;
use App\Models\ParentMessage;
use App\Models\StudentHifzEnrollment;
use App\Models\Tenant;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    // Tuesday 10 March 2026, 08:10 in Karachi.
    $this->here = attendanceMadrasa();
    $this->madrasa = $this->here['tenant'];
    [$this->ahmad, $this->bilal, $this->umar] = $this->here['students'];
    $this->home = fn () => openAs($this->here['teacher'], $this->madrasa)->get(route('staff.dashboard'))->assertOk();
});

test('class and Hifz rosters can find students beyond the first page', function () {
    foreach (range(1, 26) as $number) {
        $student = owned($this->madrasa, \App\Models\Student::class, [
            'name' => sprintf('Roster %02d', $number), 'class_id' => $this->here['class']->id, 'status' => 'active',
        ]);
        owned($this->madrasa, StudentHifzEnrollment::class, ['student_id' => $student->id, 'hifz_program' => true]);
    }
    openAs($this->here['teacher'], $this->madrasa)
        ->get(route('teacher.classes.show', ['class' => $this->here['class']->id, 'view' => 'students', 'student_search' => 'Roster 26']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->has('students', 1)->where('students.0.name', 'Roster 26'));
    $this->get(route('teacher.hifz.index', ['student_page' => 2]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('students', 2)->where('totalStudents', 26));
    $this->get(route('teacher.hifz.index', ['search' => 'Roster 26', 'left' => 1]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('students', 1)->where('students.0.name', 'Roster 26'));
});

test('a teacher reads what the notifications say, and only those of this madrasa', function () {
    $tell = fn (int $person, int $madrasa, string $title, ?string $read = null) => DatabaseNotification::query()->create([
        'id' => (string) Str::uuid(), 'type' => 'news', 'notifiable_type' => $this->here['teacher']->getMorphClass(), 'notifiable_id' => $person,
        'data' => ['tenant_id' => $madrasa, 'title' => $title, 'message' => "About {$title}"], 'read_at' => $read,
    ]);
    $me = $this->here['teacher']->id;
    $elsewhere = Tenant::create(['name' => 'Elsewhere']);
    $tell($me, $this->madrasa->id, 'Syllabus is late');
    $tell($me, $this->madrasa->id, 'Seen already', now()->toDateTimeString());
    $tell($me, $elsewhere->id, 'Of another madrasa');
    $tell($this->here['owner']->id, $this->madrasa->id, 'For the owner');

    ($this->home)()->assertInertia(fn (Assert $page) => $page->has('notifications', 1)
        ->where('notifications.0.title', 'Syllabus is late')->where('notifications.0.detail', 'About Syllabus is late'));
});

test('a notice for a class reaches only the teachers of that class', function () {
    $notice = fn (string $title, array $for) => owned($this->madrasa, Notice::class, ['title' => $title, 'type' => 'general', 'is_published' => true, 'published_at' => '2026-03-09', ...$for]);
    $notice('Everyone', ['audience' => 'all']);
    $notice('Ula only', ['audience' => 'class', 'class_id' => $this->here['class']->id]);
    $notice('Sania only', ['audience' => 'class', 'class_id' => $this->here['other']->id]);
    $notice('Not published', ['audience' => 'all', 'is_published' => false]);

    ($this->home)()->assertInertia(fn (Assert $page) => $page->has('announcements', 2)
        ->where('announcements.0.title', 'Ula only')->where('announcements.1.title', 'Everyone'));
    $this->get(route('teacher.notices'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('teacher/notices')->has('notices.data', 2)
        ->where('notices.data.0.title', 'Ula only')->where('notices.data.0.isNew', true)->where('notices.data.1.title', 'Everyone'));
});

test('the list of lessons to write down holds Hifz and Nazra students only', function () {
    owned($this->madrasa, StudentHifzEnrollment::class, ['student_id' => $this->ahmad->id, 'hifz_program' => true]);
    owned($this->madrasa, StudentHifzEnrollment::class, ['student_id' => $this->bilal->id, 'hifz_program' => false, 'nazra_program' => true]);
    // Umar learns neither.
    ($this->home)()->assertInertia(fn (Assert $page) => $page->has('hifzPending', 2)->where('hifzPending.0.name', 'Ahmad')->where('hifzPending.1.name', 'Bilal'));

    owned($this->madrasa, HifzLog::class, ['student_id' => $this->ahmad->id, 'date' => '2026-03-10', 'type' => 'sabaq', 'from_ref' => '', 'to_ref' => '', 'status' => 'completed']);
    ($this->home)()->assertInertia(fn (Assert $page) => $page->has('hifzPending', 1)->where('hifzPending.0.name', 'Bilal'));
});

test('each class shows how far the registers of today are', function () {
    attended($this->ahmad, '2026-03-10', 'present');
    attended($this->bilal, '2026-03-10', 'absent');
    attended($this->umar, '2026-03-09', 'present');

    ($this->home)()->assertInertia(fn (Assert $page) => $page->has('classes', 1)
        ->where('classes.0.name', 'Ula')->where('classes.0.studentCount', 3)
        ->where('classes.0.today.0.marked', 2)->where('classes.0.today.1.marked', 0)->where('dayOff', null));

    // One record for the whole day stands for each register; nobody is counted twice.
    attended($this->ahmad, '2026-03-10', 'present', 'daily');
    attended($this->umar, '2026-03-10', 'present', 'daily');
    ($this->home)()->assertInertia(fn (Assert $page) => $page
        ->where('classes.0.today.0.marked', 3)->where('classes.0.today.1.marked', 2));
});

test('a teacher sees what parents wrote, not their own messages', function () {
    $write = fn (string $direction, string $subject) => owned($this->madrasa, ParentMessage::class, [
        'student_id' => $this->ahmad->id, 'class_id' => $this->ahmad->class_id, 'guardian_name' => 'Father', 'direction' => $direction, 'subject' => $subject, 'body' => 'Text',
    ]);
    $write('in', 'From home');
    $write('out', 'From the madrasa');

    ($this->home)()->assertInertia(fn (Assert $page) => $page->has('parentMessages', 1)
        ->where('parentMessages.0.subject', 'From home')->where('parentMessages.0.student', 'Ahmad')->where('parentMessages.0.isNew', true));
});

test('the Hifz page opens the asked day with its lessons and what was learnt lately', function () {
    owned($this->madrasa, StudentHifzEnrollment::class, ['student_id' => $this->ahmad->id, 'hifz_program' => true]);
    owned($this->madrasa, StudentHifzEnrollment::class, ['student_id' => $this->here['stranger']->id, 'hifz_program' => true]);
    $lesson = fn (string $date, string $type, int $para, int $page) => owned($this->madrasa, HifzLog::class, [
        'student_id' => $this->ahmad->id, 'date' => $date, 'type' => $type, 'status' => 'completed', 'from_ref' => '', 'to_ref' => '', 'para' => $para, 'page_from' => $page, 'page_to' => $page, 'grade' => 'good',
    ]);
    $lesson('2026-02-01', 'sabaq', 1, 5);
    $lesson('2026-03-07', 'sabaq', 2, 22);
    $lesson('2026-03-08', 'sabaq', 2, 23);
    $lesson('2026-03-08', 'manzil', 1, 3);
    $open = fn (array $query = []) => openAs($this->here['teacher'], $this->madrasa)->get(route('teacher.hifz.index', $query));

    $open(['date' => '2026-03-08'])->assertOk()->assertInertia(fn (Assert $page) => $page->component('teacher/hifz')
        ->where('date', '2026-03-08')->where('today', '2026-03-10')
        // Not the student of another class.
        ->has('students', 1)->where('students.0.name', 'Ahmad')->where('students.0.hifz', true)
        ->has('students.0.logs', 2)
        // A week back, the newest first; the lesson of February is too old.
        ->has('students.0.sabqiSuggestions', 2)->where('students.0.sabqiSuggestions.0.page_from', 23)->where('students.0.sabqiSuggestions.1.page_from', 22));
    $open()->assertInertia(fn (Assert $page) => $page->where('date', '2026-03-10')->has('students.0.logs', 0));
    // A day that has not come yet is today.
    $open(['date' => '2026-04-01'])->assertInertia(fn (Assert $page) => $page->where('date', '2026-03-10'));

    // Zero days: only the para the student is in now, however long ago.
    $this->madrasa->forceFill(['hifz_settings' => ['sabqi_window_days' => 0]])->save();
    $open()->assertInertia(fn (Assert $page) => $page->has('students.0.sabqiSuggestions', 2)
        ->where('students.0.sabqiSuggestions.0.para', 2)->where('students.0.sabqiSuggestions.1.para', 2));
});

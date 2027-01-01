<?php

use App\Models\HifzLog;
use App\Models\Homework;
use App\Models\Notice;
use App\Models\StudentHifzEnrollment;
use App\Models\Tenant;
use App\Models\TimetableSlot;
use App\Services\HomepageSettings;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    // Tuesday 10 March 2026, 08:10 in Karachi.
    $this->here = attendanceMadrasa();
    $this->madrasa = $this->here['tenant'];
    [$this->student, $this->classmate] = $this->here['students'];
    $this->pupil = member($this->madrasa, Tenant::ROLE_STUDENT);
    $this->student->forceFill(['user_id' => $this->pupil->id])->saveQuietly();
    $this->open = fn (string $page = 'dashboard') => openAs($this->pupil, $this->madrasa)->get("/student/{$page}")->assertOk();
});

test('prayer times come from the place that the madrasa saved', function () {
    ($this->open)()->assertInertia(fn (Assert $page) => $page->has('prayer.times', 0));

    openAs($this->here['owner'], $this->madrasa)->patch(route('admin.settings.update'), [
        'name' => $this->madrasa->name, 'timezone' => 'Asia/Karachi', 'city' => 'Lahore', 'whatsapp' => '0300 1234567',
        'prayer' => [...app(HomepageSettings::class)->get()['prayer'], 'city' => ['en' => 'Lahore', 'ur' => 'لاہور', 'ar' => ''], 'latitude' => 31.5204, 'longitude' => 74.3587],
    ])->assertSessionHasNoErrors();

    ($this->open)()->assertInertia(fn (Assert $page) => $page->where('prayer.city', 'Lahore')->has('prayer.times', 5)
        ->where('prayer.times.0.name', 'fajr')->where('prayer.times.4.name', 'isha'));
});

test('the lessons of today say which one is on and which comes next', function () {
    $slot = fn (int $weekday, string $from, string $to, array $more = []) => owned($this->madrasa, TimetableSlot::class, [
        'class_id' => $this->here['class']->id, 'weekday' => $weekday, 'starts_at' => $from, 'ends_at' => $to, 'room' => 'Room 1', ...$more,
    ]);
    $slot(2, '07:00', '07:45');
    $slot(2, '08:00', '08:45', ['live_url' => 'javascript:alert(1)']);
    $slot(2, '10:00', '10:45');
    $slot(3, '09:00', '09:45');

    ($this->open)()->assertInertia(fn (Assert $page) => $page->has('timetable', 4)->has('upcoming', 3)->where('kpis.todayClasses', 3)
        ->where('upcoming.0.isPast', true)
        ->where('upcoming.1.isCurrent', true)->where('upcoming.1.minutesUntil', 0)
        // Only a real web address becomes a link.
        ->where('upcoming.1.liveUrl', null)
        ->where('upcoming.2.startsAt', '10:00')->where('upcoming.2.minutesUntil', 110)->where('upcoming.2.isCurrent', false)
        ->where('kpis.nextClassMinutes', 110));
});

test('the attendance page lists the days of this student only', function () {
    attended($this->student, '2026-03-09', 'absent');
    attended($this->student, '2026-03-10', 'present');
    attended($this->classmate, '2026-03-10', 'late');

    ($this->open)('attendance')->assertInertia(fn (Assert $page) => $page->where('section', 'attendance')->has('attendance.days', 2)
        ->where('attendance.days.0.date', '2026-03-10')->where('attendance.days.1.status', 'absent')->where('attendance.percent', 50));
    ($this->open)()->assertInertia(fn (Assert $page) => $page->has('attendance.days', 0));
});

test('the notice page holds more than the newest few', function () {
    foreach (range(1, 9) as $number) {
        owned($this->madrasa, Notice::class, ['title' => "Notice {$number}", 'type' => 'general', 'audience' => 'all', 'is_published' => true, 'published_at' => '2026-03-09']);
    }
    owned($this->madrasa, Notice::class, ['title' => 'Other class', 'type' => 'general', 'audience' => 'class', 'class_id' => $this->here['other']->id, 'is_published' => true, 'published_at' => '2026-03-09']);

    ($this->open)()->assertInertia(fn (Assert $page) => $page->has('notices', 6));
    ($this->open)('notices')->assertInertia(fn (Assert $page) => $page->has('notices', 9)->where('notices.0.title', 'Notice 9'));
});

test('a Nazra student has a diary too, with pages and grade', function () {
    ($this->open)()->assertInertia(fn (Assert $page) => $page->where('hifz.enrolled', false));

    owned($this->madrasa, StudentHifzEnrollment::class, ['student_id' => $this->student->id, 'hifz_program' => false, 'nazra_program' => true]);
    owned($this->madrasa, HifzLog::class, [
        'student_id' => $this->student->id, 'date' => '2026-03-10', 'type' => 'sabaq', 'status' => 'completed',
        'from_ref' => 'p4', 'to_ref' => 'p5', 'para' => 1, 'page_from' => 4, 'page_to' => 5, 'grade' => 'good',
    ]);

    ($this->open)()->assertInertia(fn (Assert $page) => $page->where('hifz.enrolled', true)->has('hifz.today', 1)
        ->where('hifz.today.0.page_from', 4)->where('hifz.today.0.grade', 'good')->where('hifz.today.0.date', '2026-03-10'));
});

test('a student is told that the homework was sent', function () {
    $homework = owned($this->madrasa, Homework::class, ['class_id' => $this->here['class']->id, 'title' => 'Page 12']);

    openAs($this->pupil, $this->madrasa)->post("/student/homework/{$homework->id}/submit", ['text' => 'Done'])
        ->assertSessionHasNoErrors()->assertSessionHas('success', __('Your homework was sent.'));
});

test('hifz history pages through completed lessons', function () {
    owned($this->madrasa, StudentHifzEnrollment::class, ['student_id' => $this->student->id, 'hifz_program' => true]);
    foreach (range(1, 21) as $day) {
        owned($this->madrasa, HifzLog::class, [
            'student_id' => $this->student->id, 'date' => sprintf('2026-03-%02d', $day),
            'type' => 'sabaq', 'status' => 'completed', 'from_ref' => 'p4', 'to_ref' => 'p5',
            'para' => 1, 'page_from' => 4, 'page_to' => 5, 'grade' => 'good',
        ]);
    }
    ($this->open)('hifz?history_page=2')->assertInertia(fn (Assert $page) => $page
        ->where('section', 'hifz')->has('hifz.recent', 1)
        ->where('hifz.pagination.page', 2)->where('hifz.pagination.total', 21));
});

test('notice search covers all pages and preserves the search in pagination', function () {
    foreach (range(1, 22) as $number) {
        owned($this->madrasa, Notice::class, ['title' => "History notice {$number}", 'type' => 'general',
            'audience' => 'all', 'is_published' => true, 'published_at' => '2026-03-09']);
    }
    owned($this->madrasa, Notice::class, ['title' => 'Unique notice', 'type' => 'general',
        'audience' => 'all', 'is_published' => true, 'published_at' => '2026-03-08']);
    ($this->open)('notices?search=Unique')->assertInertia(fn (Assert $page) => $page
        ->has('notices', 1)->where('notices.0.title', 'Unique notice')->where('historySearch', 'Unique'));
    ($this->open)('notices?search=History&history_page=2')->assertInertia(fn (Assert $page) => $page
        ->has('notices', 2)->where('historyPagination.page', 2)->where('historyPagination.total', 22));
});

test('fee and remark histories include older records on later pages', function () {
    foreach (range(1, 21) as $number) {
        billFor($this->student, $this->here['owner'], 100);
        owned($this->madrasa, \App\Models\StudentRemark::class, [
            'student_id' => $this->student->id, 'teacher_id' => $this->here['teacher']->id,
            'date' => '2026-03-10', 'category' => 'general', 'body' => "Remark {$number}",
        ]);
    }
    ($this->open)('fees?history_page=2')->assertInertia(fn (Assert $page) => $page
        ->has('fees.history', 1)->where('fees.amount', 2100)->where('historyPagination.total', 21));
    ($this->open)('remarks?history_page=2')->assertInertia(fn (Assert $page) => $page
        ->has('remarks', 1)->where('historyPagination.page', 2)->where('historyPagination.total', 21));
});

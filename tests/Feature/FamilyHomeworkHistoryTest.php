<?php

use App\Models\Homework;
use App\Models\HomeworkSubmission;
use App\Models\StudentGuardian;
use App\Models\Tenant;
use App\Models\TimetableSlot;
use App\Services\Attendance\StudyHours;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

test('student and parent can find older pending homework and page through history', function () {
    $school = attendanceMadrasa();
    $child = $school['students'][0];
    $pupil = member($school['tenant'], Tenant::ROLE_STUDENT);
    $child->forceFill(['user_id' => $pupil->id])->saveQuietly();
    $parent = member($school['tenant'], Tenant::ROLE_PARENT);
    owned($school['tenant'], StudentGuardian::class, ['student_id' => $child->id, 'user_id' => $parent->id, 'name' => 'Father', 'relationship' => 'father']);
    $first = null;
    for ($i = 0; $i < 65; $i++) {
        $work = owned($school['tenant'], Homework::class, ['class_id' => $child->class_id, 'title' => sprintf('Lesson %02d', $i), 'due_at' => now()->subDay()]);
        $first ??= $work;
    }
    owned($school['tenant'], HomeworkSubmission::class, ['homework_id' => $first->id, 'student_id' => $child->id, 'status' => 'graded']);

    openAs($pupil, $school['tenant'])->get('/student/homework?hw_search=Lesson%2000&hw_status=graded')
        ->assertOk()->assertInertia(fn (Assert $page) => $page->has('homework', 1)->where('homework.0.id', $first->id)
        ->where('kpis.dueHomework', 64)->where('kpis.overdueHomework', 64));
    openAs($parent, $school['tenant'])->get("/parent/children/{$child->id}?view=studies&hw_status=pending&hw_page=2")
        ->assertOk()->assertInertia(fn (Assert $page) => $page->has('homework', 15)
        ->where('homeworkPagination.page', 2)->where('homeworkPagination.total', 64));
    openAs($parent, $school['tenant'])->get("/parent/children/{$child->id}?view=studies&hw_search=Lesson%2000&hw_status=graded")
        ->assertOk()->assertInertia(fn (Assert $page) => $page->has('homework', 1)->where('homework.0.id', $first->id));
});

test('study minutes use session times, half days and recorded checkout without double counting', function () {
    $hours = app(StudyHours::class);
    $slots = [['starts_at' => '08:00', 'ends_at' => '12:00'], ['starts_at' => '13:00', 'ends_at' => '15:00']];
    $sessions = [['key' => 'morning', 'starts' => '08:00', 'ends' => '12:00'], ['key' => 'evening', 'starts' => '13:00', 'ends' => '15:00']];
    $record = fn (string $session, string $status, ?string $in = null, ?string $out = null) => ['session' => $session, 'status' => $status, 'check_in' => $in, 'check_out' => $out];

    expect($hours->minutes($slots, [$record('morning', 'present')], $sessions))->toBe(240.0)
        ->and($hours->minutes($slots, [$record('morning', 'half_day')], $sessions))->toBe(120.0)
        ->and($hours->minutes($slots, [$record('morning', 'late', '09:00', '11:00')], $sessions))->toBe(120.0)
        ->and($hours->minutes($slots, [$record('morning', 'present'), $record('evening', 'present')], $sessions))->toBe(360.0)
        ->and($hours->minutes($slots, [$record('daily', 'present'), $record('morning', 'present')], $sessions))->toBe(360.0)
        ->and($hours->minutes($slots, [$record('morning', 'absent')], $sessions))->toBe(0.0);
});

test('weekly study hours use the attendance class timetable and compare the previous week', function () {
    $school = attendanceMadrasa(settings: ['sessions' => [daySession('morning', '08:00', '12:00')]]);
    $student = $school['students'][0];
    owned($school['tenant'], TimetableSlot::class, [
        'class_id' => $student->class_id, 'weekday' => 2, 'starts_at' => '08:00', 'ends_at' => '12:00',
    ]);
    attended($student, '2026-03-10', 'half_day');
    attended($student, '2026-03-03', 'present');

    $weeks = app(StudyHours::class)->weeks($student, CarbonImmutable::parse('2026-03-09', 'Asia/Karachi'));
    expect($weeks['thisWeek'])->toBe(2.0)
        ->and($weeks['lastWeek'])->toBe(4.0)
        ->and($weeks['days'][1]['hours'])->toBe(2.0);
});

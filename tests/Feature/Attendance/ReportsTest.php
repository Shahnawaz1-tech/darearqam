<?php

use App\Models\Branch;
use App\Models\MadrasaClass;
use App\Models\StaffAttendance;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Attendance\Rate;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->madrasa = attendanceMadrasa();
    [$this->ahmad, $this->bilal, $this->umar] = $this->madrasa['students'];
    $this->zaid = $this->madrasa['stranger'];
    foreach (['2026-03-07' => ['present', 'absent', 'late'], '2026-03-08' => ['present', 'absent', 'late'], '2026-03-09' => ['present', 'absent', 'late'], '2026-03-10' => ['present', 'absent', 'half_day']] as $date => $statuses) {
        foreach ($statuses as $index => $status) {
            attended($this->madrasa['students'][$index], $date, $status);
        }
    }
    attended($this->zaid, '2026-03-09', 'leave');
    owned($this->madrasa['tenant'], StaffAttendance::class, ['user_id' => $this->madrasa['teacher']->id, 'date' => '2026-03-10', 'session' => 'morning', 'status' => 'late', 'check_in' => '08:40', 'role_snapshot' => 'staff']);
    /** A report as rows with the English column names. */
    $this->report = function (string $report, array $filters = [], ?User $as = null, string $area = 'admin'): array {
        $page = openAs($as ?? $this->madrasa['owner'], $this->madrasa['tenant'])->get("/{$area}/attendance/reports?".http_build_query(['report' => $report, 'from' => '2026-03-01', 'to' => '2026-03-10', ...$filters]))->assertOk();
        $data = $page->viewData('page')['props'];
        expect($data['report'])->toBe($report);

        return array_map(fn (array $row): array => array_combine(array_column($data['columns'], 'label'), $row), $data['rows']['data']);
    };
});

test('a percentage counts late as here, a half day as half, and leave only if the madrasa says so', function () {
    expect(Rate::of(['present' => 6, 'late' => 1, 'half_day' => 2, 'absent' => 1]))->toBe(80.0)
        ->and(Rate::of(['present' => 1, 'leave' => 1]))->toBe(50.0)
        ->and(Rate::of(['present' => 1, 'leave' => 1], false))->toBe(100.0)
        // Nothing marked is no percentage, and not zero.
        ->and(Rate::of([]))->toBeNull()->and(Rate::of(['excused' => 2], false))->toBeNull();
});

test('the dashboard counts what is in the records', function () {
    openAs($this->madrasa['owner'], $this->madrasa['tenant'])->get('/admin/attendance/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('attendance/dashboard')
        ->where('day.students.people', 4)->where('day.students.marked', 3)->where('day.students.unmarked', 1)
        ->where('day.students.present', 1)->where('day.students.absent', 1)->where('day.students.half_day', 1)
        ->where('day.students.percentage', 50)
        ->where('staffDay.teachers.late', 1)->where('staffDay.teachers.people', 1)
        // 4 present, 3 late and half of one, out of 13 marks.
        ->where('monthRate', 57.7)
        ->has('trend', 4)->where('trend.3.period', '2026-03-10')
        ->where('attention.absent.0.name', 'Bilal')->where('attention.absent.0.value', 4)
        ->where('attention.consecutive.0.value', 4)->where('attention.late.0.name', 'Umar')
        ->where('registers.missing', 1));
});

test('the filters of the dashboard change the numbers, and foreign choices show nothing', function () {
    $open = fn (array $filters) => openAs($this->madrasa['owner'], $this->madrasa['tenant'])->get('/admin/attendance/dashboard?'.http_build_query($filters));
    $open(['class' => $this->madrasa['other']->id])->assertInertia(fn (Assert $page) => $page->where('day.students.people', 1)->where('day.students.marked', 0)->where('day.students.percentage', null));
    $open(['to' => '2026-03-09', 'from' => '2026-03-09'])->assertInertia(fn (Assert $page) => $page->where('day.students.leave', 1)->where('day.students.marked', 4)->has('trend', 1));
    $open(['student' => $this->bilal->id])->assertInertia(fn (Assert $page) => $page->where('periodRate', 0)->where('day.students.people', 1));
    $open(['session' => 'evening'])->assertInertia(fn (Assert $page) => $page->where('day.students.marked', 0));
    $foreign = attendanceMadrasa('Other Madrasa');
    $open(['class' => $foreign['class']->id])->assertInertia(fn (Assert $page) => $page->where('day.students.people', 0));
});

test('a record from before there were sessions stands for its whole day', function () {
    foreach ($this->madrasa['students'] as $student) {
        attended($student, '2026-03-04', 'present', 'daily');
    }
    openAs($this->madrasa['owner'], $this->madrasa['tenant'])->get('/admin/attendance/dashboard?to=2026-03-04')
        // Two sessions are open for the one student without a record.
        ->assertInertia(fn (Assert $page) => $page->where('day.students.marked', 3)->where('day.students.expected', 5)->where('day.students.unmarked', 2));
});

test('a day off expects nobody', function () {
    $this->madrasa['tenant']->forceFill(['attendance_settings' => ['working_days' => [0, 1, 3, 4, 6]]])->save();
    openAs($this->madrasa['owner'], $this->madrasa['tenant'])->get('/admin/attendance/dashboard')
        ->assertInertia(fn (Assert $page) => $page->where('day.students.expected', 0)->where('day.students.unmarked', 0)->whereNot('dayOff', null));
});

test('student reports hold the right people and numbers', function () {
    $monthly = collect(($this->report)('monthly'))->keyBy('Student');
    expect($monthly['Bilal'])->Absent->toBe(4)->Present->toBe(0)->and($monthly['Bilal']['Attendance %'])->toEqual(0)
        ->and($monthly['Umar'])->Late->toBe(3)->and($monthly)->toHaveCount(4)
        ->and(collect(($this->report)('percentage'))->pluck('Student')->all())->toBe(['Zaid', 'Bilal', 'Umar', 'Ahmad'])
        ->and(collect(($this->report)('absence'))->pluck('Student')->all())->toBe(['Bilal'])
        ->and(collect(($this->report)('late'))->pluck('Student')->all())->toBe(['Umar'])
        ->and(collect(($this->report)('consecutive'))->pluck('Student')->all())->toBe(['Bilal'])
        ->and(($this->report)('history'))->toHaveCount(13)
        ->and(($this->report)('daily'))->toHaveCount(4)
        ->and(($this->report)('classes'))->toHaveCount(2)
        ->and(($this->report)('monthly', ['search' => 'Ahm']))->toHaveCount(1)
        ->and(($this->report)('monthly', ['class' => $this->madrasa['other']->id]))->toHaveCount(1);
});

test('every report opens, downloads and prints', function () {
    // The limit of downloads per minute is not the subject here.
    $this->withoutMiddleware(ThrottleRequests::class);
    $offered = openAs($this->madrasa['owner'], $this->madrasa['tenant'])->get('/admin/attendance/reports')->viewData('page')['props']['reports'];
    $all = array_merge(...array_values($offered));
    expect($all)->toHaveCount(22);
    foreach ($all as $report) {
        ($this->report)($report);
        $this->get("/admin/attendance/reports/export?report={$report}&from=2026-03-01&to=2026-03-10")->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->get("/admin/attendance/reports/print?report={$report}&from=2026-03-01&to=2026-03-10")->assertOk();
    }
    $file = $this->get('/admin/attendance/reports/export?report=monthly&from=2026-03-01&to=2026-03-10')->streamedContent();
    expect($file)->toContain('Bilal')->toContain('Zaid');
});

test('a name that looks like a formula stays text in the download', function () {
    Student::withoutGlobalScopes()->whereKey($this->ahmad->id)->update(['name' => '=HYPERLINK("http://x")']);
    $file = openAs($this->madrasa['owner'], $this->madrasa['tenant'])->get('/admin/attendance/reports/export?report=monthly&from=2026-03-01&to=2026-03-10')->streamedContent();

    expect($file)->not->toMatch('/(^|,)"?=HYPERLINK/m');
});

test('a teacher sees reports and history of the own classes only, and no staff', function () {
    $names = collect(($this->report)('monthly', [], $this->madrasa['teacher'], 'teacher'))->pluck('Student');
    expect($names->all())->toBe(['Ahmad', 'Bilal', 'Umar'])
        ->and(($this->report)('monthly', ['class' => $this->madrasa['other']->id], $this->madrasa['teacher'], 'teacher'))->toBe([])
        ->and(($this->report)('monthly', ['student' => $this->zaid->id], $this->madrasa['teacher'], 'teacher'))->toBe([]);
    $this->get('/teacher/attendance/reports?report=teachers')->assertInertia(fn (Assert $page) => $page->where('report', 'monthly')->where('reports.staff', []));
    expect($this->get('/teacher/attendance/reports/export?report=history&from=2026-03-01&to=2026-03-10')->streamedContent())->not->toContain('Zaid');
    $this->get('/teacher/attendance/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page->where('staffDay', null)->where('day.students.people', 3));
    $this->get('/admin/attendance/reports')->assertForbidden();
});

test('a branch admin sees the own branch in every list', function () {
    $tenant = $this->madrasa['tenant'];
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);
    $class = owned($tenant, MadrasaClass::class, ['name' => 'Branch class', 'type' => 'general', 'session' => '2026', 'is_active' => true, 'branch_id' => $branch->id]);
    attended(owned($tenant, Student::class, ['name' => 'Here', 'class_id' => $class->id, 'status' => 'active', 'branch_id' => $branch->id]), '2026-03-10', 'present');
    $admin = member($tenant, Tenant::ROLE_BRANCH_ADMIN, $branch);
    expect(collect(($this->report)('monthly', [], $admin))->pluck('Student')->all())->toBe(['Here'])
        ->and(collect(($this->report)('history', ['branch' => 999], $admin))->pluck('Student')->all())->toBe(['Here'])
        ->and(($this->report)('teachers', [], $admin))->toBe([]);
    $this->get('/admin/attendance/dashboard')->assertInertia(fn (Assert $page) => $page->where('day.students.people', 1)->where('day.students.percentage', 100));
});

test('students and parents see only their own', function () {
    $student = member($this->madrasa['tenant'], Tenant::ROLE_STUDENT);
    Student::withoutGlobalScopes()->whereKey($this->bilal->id)->update(['user_id' => $student->id]);
    openAs($student, $this->madrasa['tenant'])->get('/student/attendance')->assertOk()->assertSee('2026-03-10')->assertDontSee('Umar');
    foreach (['/admin/attendance', '/admin/attendance/reports', '/teacher/attendance', '/teacher/attendance/reports', '/staff/attendance'] as $page) {
        expect($this->get($page)->status())->toBeIn([403, 404]);
    }
});

test('the history tells who changed what', function () {
    openAs($this->madrasa['owner'], $this->madrasa['tenant'])->post('/admin/attendance', marks([[$this->bilal, 'excused']], ['reason' => 'Letter from the doctor']))->assertSessionHasNoErrors();
    $this->get('/admin/attendance/history')->assertOk()->assertInertia(fn (Assert $page) => $page->has('changes.data', 1)
        ->where('changes.data.0.name', 'Bilal')->where('changes.data.0.from', 'absent')->where('changes.data.0.to', 'excused')
        ->where('changes.data.0.reason', 'Letter from the doctor')->where('changes.data.0.by', $this->madrasa['owner']->name));
    openAs($this->madrasa['teacher'], $this->madrasa['tenant'])->get('/teacher/attendance/history?class='.$this->madrasa['other']->id)->assertInertia(fn (Assert $page) => $page->has('changes.data', 0));
});

test('the numbers on the student page add up to all their sessions', function () {
    $user = User::factory()->create();
    $this->madrasa['tenant']->users()->attach($user->id, ['role' => 'student']);
    $this->umar->forceFill(['user_id' => $user->id])->save();
    attended($this->umar, '2026-03-05', 'leave');
    attended($this->umar, '2026-03-04', 'absent');

    // Three times late, a half day, one leave and one absence.
    openAs($user, $this->madrasa['tenant'])->get('/student/attendance')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('attendance.present', 3)->where('attendance.absent', 1)->where('attendance.other', 2)->where('attendance.total', 6)->etc());
});

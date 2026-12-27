<?php

use App\Models\AcademicSession;
use App\Models\AdmissionApplication;
use App\Models\AttendanceCorrection;
use App\Models\Branch;
use App\Models\ContactInquiry;
use App\Models\Exam;
use App\Models\LeaveRequest;
use App\Models\Student;
use App\Models\TeachingHoliday;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    // Tuesday 10 March 2026, 08:10 in Karachi. "Ula" is in the main branch, "Sania" in the second.
    $this->here = attendanceMadrasa('Office Madrasa', ['sessions' => [daySession('morning', '08:00', '12:00'), daySession('evening', '16:00', '18:00')]]);
    $this->madrasa = $this->here['tenant'];
    $this->main = owned($this->madrasa, Branch::class, ['name' => 'Main', 'is_active' => true]);
    $this->second = owned($this->madrasa, Branch::class, ['name' => 'Second', 'is_active' => true]);
    foreach ([$this->here['class'], ...$this->here['students']] as $row) {
        $row->forceFill(['branch_id' => $this->main->id])->saveQuietly();
    }
    foreach ([$this->here['other'], $this->here['stranger']] as $row) {
        $row->forceFill(['branch_id' => $this->second->id])->saveQuietly();
    }
    $this->ahmad = $this->here['students'][0];
    $this->home = fn (User $user, array $query = []) => openAs($user, $this->madrasa)->get(route('admin.dashboard', $query))->assertOk();
    $this->waits = function (User $user, array $query = []): array {
        $found = [];
        ($this->home)($user, $query)->assertInertia(function (Assert $page) use (&$found): void {
            $found = collect($page->toArray()['props']['tasks'])->pluck('count', 'key')->all();
        });

        return $found;
    };
});

/** One of everything that can wait, about this student. */
function waitingWork(Tenant $madrasa, Student $student, User $worker): void
{
    owned($madrasa, AdmissionApplication::class, ['branch_id' => $student->branch_id, 'status' => 'pending']);
    owned($madrasa, AdmissionApplication::class, ['branch_id' => $student->branch_id, 'status' => 'draft']);
    owned($madrasa, Student::class, ['name' => 'New one', 'status' => 'pending_admission', 'branch_id' => $student->branch_id, 'admission_number' => 'new-'.$student->id]);
    $leave = ['from_date' => '2026-03-11', 'to_date' => '2026-03-12', 'reason' => 'Unwell', 'status' => 'pending'];
    owned($madrasa, LeaveRequest::class, ['student_id' => $student->id, ...$leave]);
    owned($madrasa, LeaveRequest::class, ['student_id' => $student->id, ...$leave, 'status' => 'approved']);
    owned($madrasa, LeaveRequest::class, ['user_id' => $worker->id, ...$leave]);
    owned($madrasa, AttendanceCorrection::class, ['student_id' => $student->id, 'date' => '2026-03-09', 'session' => 'morning', 'requested_status' => 'present', 'reason' => 'Was here', 'status' => 'pending']);
    foreach (['2026-03-05' => [], '2026-03-06' => ['is_published' => true], '2026-03-07' => ['cancelled_at' => now()], '2026-03-20' => []] as $date => $more) {
        owned($madrasa, Exam::class, ['class_id' => $student->class_id, 'title' => "Exam {$date}", 'type' => 'test', 'exam_date' => $date, 'session' => '2026', ...$more]);
    }
}

test('the office sees what waits, each with the page where it is done', function () {
    waitingWork($this->madrasa, $this->ahmad, member($this->madrasa, Tenant::ROLE_STAFF, $this->main));
    owned($this->madrasa, ContactInquiry::class, ['name' => 'Karim', 'phone' => '03001234567', 'topic' => 'admission', 'message' => 'Any places?', 'status' => 'new']);
    owned($this->madrasa, ContactInquiry::class, ['name' => 'Salim', 'phone' => '03001234568', 'topic' => 'admission', 'message' => 'Thanks', 'status' => 'resolved']);
    User::factory()->create(['registration_status' => 'pending', 'registration_role' => Tenant::ROLE_PARENT, 'registration_tenant_id' => $this->madrasa->id]);

    expect(($this->waits)($this->here['owner']))->toBe([
        'registers' => 2, 'applications' => 1, 'admissions' => 1, 'leave' => 1, 'staffLeave' => 1, 'corrections' => 1, 'results' => 1, 'registrations' => 1, 'inquiries' => 1,
    ]);

    ($this->home)($this->here['owner'])->assertInertia(function (Assert $page): void {
        foreach ($page->toArray()['props']['tasks'] as $task) {
            $this->get($task['href'])->assertOk();
        }
    });
});

test('nothing waits in a madrasa where all is done, and never the work of another madrasa', function () {
    foreach ([...$this->here['students'], $this->here['stranger']] as $student) {
        attended($student, '2026-03-10', 'present');
    }
    $elsewhere = attendanceMadrasa('Elsewhere');
    waitingWork($elsewhere['tenant'], $elsewhere['students'][0], $elsewhere['teacher']);
    owned($elsewhere['tenant'], ContactInquiry::class, ['name' => 'Someone', 'phone' => '03009999999', 'topic' => 'admission', 'message' => 'Secret', 'status' => 'new']);
    User::factory()->create(['registration_status' => 'pending', 'registration_role' => Tenant::ROLE_PARENT, 'registration_tenant_id' => $elsewhere['tenant']->id]);
    app(TenantContext::class)->initialize(new Collection([$this->madrasa]), $this->madrasa);

    expect(($this->waits)($this->here['owner']))->toBe([]);
});

test('a branch admin sees the work of the own branch only, whatever the address says', function () {
    waitingWork($this->madrasa, $this->ahmad, member($this->madrasa, Tenant::ROLE_STAFF, $this->main));
    // A registration has no branch yet, so it is for the office of the whole madrasa.
    User::factory()->create(['registration_status' => 'pending', 'registration_role' => Tenant::ROLE_PARENT, 'registration_tenant_id' => $this->madrasa->id]);
    $of = fn (?Branch $branch): User => member($this->madrasa, Tenant::ROLE_BRANCH_ADMIN, $branch);
    $all = ['registers' => 1, 'applications' => 1, 'admissions' => 1, 'leave' => 1, 'staffLeave' => 1, 'corrections' => 1, 'results' => 1];

    expect(($this->waits)($of($this->main)))->toBe($all)
        ->and(($this->waits)($of($this->second), ['branch_id' => $this->main->id]))->toBe(['registers' => 1])
        // Without a branch there is nothing to see.
        ->and(($this->waits)($of(null)))->toBe([])
        // The owner chooses.
        ->and(($this->waits)($this->here['owner'], ['branch_id' => $this->main->id]))->toBe([...$all, 'registrations' => 1])
        ->and(($this->waits)($this->here['owner'], ['branch_id' => $this->second->id]))->toBe(['registers' => 1, 'registrations' => 1]);
});

test('attendance is asked for only while it can be taken', function () {
    $registers = function (string $time): int {
        $this->travelTo(CarbonImmutable::parse($time, 'Asia/Karachi'));

        return ($this->waits)($this->here['owner'])['registers'] ?? 0;
    };
    attended($this->here['stranger'], '2026-03-10', 'present');

    expect($registers('2026-03-10 05:00'))->toBe(0)
        ->and($registers('2026-03-10 09:00'))->toBe(1)
        // The evening is not near yet.
        ->and($registers('2026-03-10 13:00'))->toBe(0)
        ->and($registers('2026-03-10 16:30'))->toBe(2);

    owned($this->madrasa, TeachingHoliday::class, ['name' => 'Eid', 'starts_on' => '2026-03-11', 'ends_on' => '2026-03-11']);
    expect($registers('2026-03-11 09:00'))->toBe(0);
});

test('the attendance of the week and the month is told day by day, for one branch if asked', function () {
    [, $bilal, $umar] = $this->here['students'];
    attended($this->ahmad, '2026-03-02', 'absent');
    attended($this->ahmad, '2026-03-09', 'present');
    attended($bilal, '2026-03-09', 'late');
    attended($umar, '2026-03-09', 'absent');
    attended($this->here['stranger'], '2026-03-09', 'absent');
    attended($this->here['stranger'], '2026-03-10', 'present');

    ($this->home)($this->here['owner'])->assertInertia(fn (Assert $page) => $page
        ->where('filters.attendance_period', 'week')->has('attendanceTrend', 2)
        ->where('attendanceTrend.0.period', '2026-03-09')->where('attendanceTrend.0.percentage', 50)
        ->where('attendanceTrend.0.marked', 4)->where('attendanceTrend.0.absent', 2)->where('attendanceTrend.0.late', 1)->where('attendanceTrend.0.leave', 0)
        ->where('stats.presentToday', 1)->where('stats.attendanceRate', 100));
    ($this->home)($this->here['owner'], ['attendance_period' => 'month', 'branch_id' => $this->main->id])->assertInertia(fn (Assert $page) => $page
        ->has('attendanceTrend', 2)->where('attendanceTrend.0.period', '2026-03-02')->where('attendanceTrend.0.percentage', 0)
        ->where('attendanceTrend.1.marked', 3)->where('stats.attendanceRate', null)
        ->has('classes', 1)->where('classes.0.name', 'Ula')->where('classes.0.student_count', 3)
        ->where('stats.activeStudents', 3)->where('stats.totalClasses', 1)->where('stats.totalBranches', 1));
    // An old bookmark with another period still opens.
    ($this->home)($this->here['owner'], ['attendance_period' => 'custom'])->assertInertia(fn (Assert $page) => $page->where('filters.attendance_period', 'week'));
});

test('a student without a written session is counted in the one that runs now', function () {
    [$ahmad, $bilal, $umar] = $this->here['students'];
    $year = fn (string $name, bool $current): AcademicSession => owned($this->madrasa, AcademicSession::class, ['name' => $name, 'code' => $name, 'starts_at' => '2026-01-01', 'ends_at' => '2026-12-31', 'is_current' => $current, 'is_active' => true]);
    [$now, $before] = [$year('2026', true), $year('2025', false)];
    $ahmad->forceFill(['academic_session_id' => $now->id])->saveQuietly();
    $bilal->forceFill(['academic_session_id' => $before->id])->saveQuietly();
    // Umar and Zaid have none.
    $count = fn (array $query, int $students) => ($this->home)($this->here['owner'], $query)->assertInertia(fn (Assert $page) => $page->where('stats.activeStudents', $students)->has('academicSessions', 2));

    $count([], 3);
    $count(['academic_session_id' => $now->id], 3);
    $count(['academic_session_id' => $before->id], 1);
});

test('admitted this month goes by the day of admission, not by the day it was typed in', function () {
    [$ahmad, $bilal, $umar] = $this->here['students'];
    $ahmad->forceFill(['admission_date' => '2024-07-04'])->saveQuietly();
    $bilal->forceFill(['admission_date' => '2026-03-01'])->saveQuietly();
    $umar->forceFill(['admission_date' => '2026-03-10'])->saveQuietly();
    $this->here['stranger']->forceFill(['admission_date' => null, 'created_at' => '2026-01-05'])->saveQuietly();

    ($this->home)($this->here['owner'])->assertInertia(fn (Assert $page) => $page->where('stats.admittedThisMonth', 2));
});

test('nobody else opens the home page of the office', function (string $role) {
    openAs(member($this->madrasa, $role), $this->madrasa)->get(route('admin.dashboard'))->assertForbidden();
})->with([Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER, Tenant::ROLE_ACCOUNTANT, Tenant::ROLE_COMPUTER_OPERATOR, Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT]);

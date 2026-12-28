<?php

use App\Jobs\SendAttendanceReminders;
use App\Models\Attendance;
use App\Models\AttendanceRequest;
use App\Models\Branch;
use App\Models\LeaveRequest;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentSection;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Academics\TeacherRoles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->settings = [
        'sessions' => [daySession('morning', '08:00', '12:00')], 'open_before' => 30, 'submit_by' => 60,
        'remind_after' => 10, 'remind_every' => 30, 'remind_times' => 2,
    ];
    $this->madrasa = attendanceMadrasa(settings: $this->settings);
    ['tenant' => $this->tenant, 'owner' => $this->owner, 'teacher' => $this->teacher] = $this->madrasa;
    $this->run = function (string $time, string $date = '2026-03-10'): void {
        $this->travelTo(CarbonImmutable::parse("{$date} {$time}", 'Asia/Karachi'));
        dispatch_sync(new SendAttendanceReminders);
    };
    $this->news = fn (User $user, string $category = 'reminder') => DB::table('notifications')->where('notifiable_id', $user->id)->orderBy('created_at')->get()
        ->map(fn (object $row): array => json_decode($row->data, true))->where('category', $category)->values();
    $this->requests = fn () => AttendanceRequest::withoutGlobalScopes()->orderBy('class_id')->orderBy('section_key')->get();
    $this->rules = fn (array $more) => $this->tenant->forceFill(['attendance_settings' => [...$this->settings, ...$more]])->save();
});

test('the teacher of a class is asked at the set time, again after a while, and not more often than set', function () {
    ($this->run)('08:05');
    expect(($this->news)($this->teacher))->toHaveCount(0);
    ($this->run)('08:10');
    ($this->run)('08:15');
    $news = ($this->news)($this->teacher);
    expect($news)->toHaveCount(1)
        ->and($news[0]['action_url'])->toContain('/teacher/attendance?')->toContain("class_id={$this->madrasa['class']->id}")->toContain('session=morning')
        ->and($news[0]['message'])->toContain('Ula')->not->toContain('Sania');
    ($this->run)('08:41');
    ($this->run)('09:15');
    ($this->run)('10:00');
    expect(($this->news)($this->teacher))->toHaveCount(2)
        ->and(($this->requests)()->firstWhere('class_id', $this->madrasa['class']->id))->reminders->toBe(2)->teacher_ids->toBe([$this->teacher->id]);
});

test('a session can have its own time for the reminder', function () {
    ($this->rules)(['sessions' => [[...daySession('morning', '08:00', '12:00'), 'remind_at' => '07:50']]]);
    ($this->run)('07:49');
    expect(($this->news)($this->teacher))->toHaveCount(0);
    ($this->run)('07:50');
    expect(($this->news)($this->teacher))->toHaveCount(1);
});

test('the admin makes a session of their own, and register, teacher and reminder follow its hours', function () {
    $save = function (string $starts, string $ends): void {
        $kept = collect($this->tenant->fresh()->attendance_settings['sessions'])->firstWhere('name', 'After Fajr');
        $page = openAs($this->owner, $this->tenant)->get('/admin/attendance/settings')->assertOk()->inertiaProps('settings');
        $this->put('/admin/attendance/settings', [...$page, 'sessions' => [
            ...array_filter($page['sessions'], fn (array $session): bool => $session['name'] !== 'After Fajr'),
            ['key' => $kept['key'] ?? null, 'name' => 'After Fajr', 'starts' => $starts, 'ends' => $ends, 'is_active' => true, 'class_ids' => [$this->madrasa['class']->id], 'section_ids' => [], 'remind_at' => null],
        ]])->assertSessionHasNoErrors();
    };
    $this->travelTo(CarbonImmutable::parse('2026-03-10 05:00', 'Asia/Karachi'));
    $save('05:30', '07:00');
    $key = collect($this->tenant->fresh()->attendance_settings['sessions'])->firstWhere('name', 'After Fajr')['key'];

    ($this->run)('05:39');
    expect(($this->news)($this->teacher))->toHaveCount(0);
    ($this->run)('05:40');
    expect(($this->news)($this->teacher))->toHaveCount(1)->and(($this->news)($this->teacher)[0]['message'])->toContain('After Fajr');

    $student = $this->madrasa['students'][0];
    openAs($this->teacher, $this->tenant)->get('/teacher/attendance')->assertInertia(fn (Assert $page) => $page->where('sessions', fn ($sessions): bool => collect($sessions)->pluck('name')->contains('After Fajr')));
    $this->post('/teacher/attendance/register', marks([[$student, 'present']], ['class_id' => $this->madrasa['class']->id, 'session' => $key]))->assertSessionHasNoErrors();
    expect(Attendance::withoutGlobalScopes()->where('student_id', $student->id)->sole())->session->toBe($key)->status->toBe('present');

    // Other hours the next day: the same session, what was marked stays, and the reminder moves.
    $save('06:00', '07:30');
    ($this->run)('06:05', '2026-03-11');
    expect(($this->news)($this->teacher))->toHaveCount(1);
    ($this->run)('06:10', '2026-03-11');
    expect(($this->news)($this->teacher))->toHaveCount(2)->and(Attendance::withoutGlobalScopes()->where('session', $key)->count())->toBe(1);
});

test('nobody is asked for a register that is in, and handing it in ends the request', function () {
    ($this->run)('08:10');
    openAs($this->teacher, $this->tenant)->post('/teacher/attendance/register', marks(
        array_map(fn (Student $student): array => [$student, 'present'], $this->madrasa['students']), ['submit' => true, 'class_id' => $this->madrasa['class']->id],
    ))->assertSessionHasNoErrors();
    expect(($this->requests)()->firstWhere('class_id', $this->madrasa['class']->id))->status->toBe('submitted')->finished_at->not->toBeNull();
    ($this->run)('08:45');
    ($this->run)('09:05');
    expect(($this->news)($this->teacher))->toHaveCount(1)
        ->and(($this->news)($this->owner))->toHaveCount(1)->and(($this->news)($this->owner)[0]['message'])->toContain('Sania')->not->toContain('Ula');
});

test('the teacher gets a confirmation and the office hears who is absent', function () {
    [$ahmad, $bilal, $umar] = $this->madrasa['students'];
    openAs($this->teacher, $this->tenant)->post('/teacher/attendance/register', marks([[$ahmad, 'absent'], [$bilal, 'present'], [$umar, 'present']], ['submit' => true, 'class_id' => $this->madrasa['class']->id]))
        ->assertSessionHasNoErrors();
    $office = ($this->news)($this->owner, 'attendance')->first(fn (array $one): bool => str_contains($one['title'], 'Ula'));
    expect($office['message'])->toContain('3 of 3')->toContain('Ahmad')->not->toContain('Bilal')
        ->and($office['action_url'])->toStartWith('/admin/attendance?')
        ->and(($this->news)($this->teacher, 'attendance'))->toHaveCount(1);
});

test('missing registers are told to the office once, a branch admin hears only of the own branch', function () {
    $branch = Branch::factory()->create(['tenant_id' => $this->tenant->id]);
    $class = owned($this->tenant, MadrasaClass::class, ['name' => 'Branch class', 'type' => 'general', 'session' => '2026', 'is_active' => true, 'branch_id' => $branch->id]);
    owned($this->tenant, Student::class, ['name' => 'Here', 'class_id' => $class->id, 'status' => 'active', 'branch_id' => $branch->id]);
    $admin = member($this->tenant, Tenant::ROLE_BRANCH_ADMIN, $branch);
    ($this->run)('08:59');
    expect(($this->news)($this->owner))->toHaveCount(0);
    ($this->run)('09:01');
    ($this->run)('09:06');
    expect(($this->news)($this->owner))->toHaveCount(1)->and(($this->news)($this->owner)[0]['title'])->toContain('3')
        ->and(($this->news)($admin))->toHaveCount(1)->and(($this->news)($admin)[0]['message'])->toContain('Branch class')->not->toContain('Ula')
        ->and(($this->requests)()->pluck('status')->unique()->all())->toBe(['overdue']);
});

test('days off, switched off reminders and closed madrasas stay silent', function () {
    ($this->rules)(['working_days' => [1, 3, 4, 5, 6]]);
    ($this->run)('09:30');
    ($this->rules)(['remind_teachers' => false, 'tell_missing' => false]);
    ($this->run)('09:30');
    expect(DB::table('notifications')->count())->toBe(0);
    ($this->rules)([]);
    $this->tenant->forceFill(['status' => Tenant::STATUS_SUSPENDED])->save();
    ($this->run)('09:30', '2026-03-11');
    expect(DB::table('notifications')->count())->toBe(0);
});

test('each section asks its own teacher, and only sections that have the session are asked', function () {
    $section = fn (string $name) => owned($this->tenant, StudentSection::class, ['class_id' => $this->madrasa['class']->id, 'name' => $name, 'is_active' => true]);
    [$first, $second] = [member($this->tenant, Tenant::ROLE_STAFF), member($this->tenant, Tenant::ROLE_STAFF)];
    [$a, $b] = [$section('A'), $section('B')];
    foreach ([[$a, $first], [$b, $second]] as [$place, $person]) {
        app(TeacherRoles::class)->set('section_teacher', $place->class_id, $place->id, null, $person->id, $this->owner);
    }
    [$ahmad, $bilal, $umar] = $this->madrasa['students'];
    foreach ([[$ahmad, $a], [$bilal, $b], [$umar, $b]] as [$student, $place]) {
        $student->forceFill(['section_id' => $place->id])->saveQuietly();
    }
    ($this->rules)(['sessions' => [[...daySession('morning', '08:00', '12:00'), 'section_ids' => [$a->id], 'section_classes' => [$this->madrasa['class']->id]]]]);
    ($this->run)('08:10');
    expect(($this->news)($first))->toHaveCount(1)->and(($this->news)($second))->toHaveCount(0)
        ->and(($this->requests)()->pluck('section_key')->all())->toBe([$a->id]);
    // The register refuses the other section too, whatever the page sends.
    openAs($this->owner, $this->tenant)->post('/admin/attendance', marks([[$bilal, 'present', ['section_id' => $b->id]]]))->assertSessionHasErrors('attendance.0.student_id');
    $this->post('/admin/attendance', marks([[$ahmad, 'present', ['section_id' => $a->id]]]))->assertSessionHasNoErrors();
});

test('a teacher who may not open the class is not asked', function () {
    $this->madrasa['other']->forceFill(['class_teacher_id' => $this->teacher->id])->saveQuietly();
    ($this->run)('08:10');
    expect(($this->news)($this->teacher))->toHaveCount(1)->and(($this->news)($this->teacher)[0]['message'])->toContain('Ula')->not->toContain('Sania');
});

test('the office can remind by hand, others cannot, and one madrasa never reaches the other', function () {
    $foreign = attendanceMadrasa('Other Madrasa', $this->settings);
    openAs($this->teacher, $this->tenant)->post('/admin/attendance/remind', ['session' => 'morning'])->assertForbidden();
    openAs($this->owner, $this->tenant)->post('/admin/attendance/remind', ['session' => 'morning', 'class_id' => $foreign['class']->id])->assertNotFound();
    $this->post('/admin/attendance/remind', ['session' => 'morning', 'class_id' => $this->madrasa['class']->id])->assertSessionHasNoErrors()->assertSessionHas('success');
    $this->post('/admin/attendance/remind', ['session' => 'morning', 'class_id' => $this->madrasa['class']->id])->assertUnprocessable();
    expect(($this->news)($this->teacher))->toHaveCount(1)->and(($this->news)($foreign['teacher']))->toHaveCount(0);
    $this->get('/admin/attendance?date=2026-03-10&session=morning')->assertInertia(fn (Assert $page) => $page->where('rules.remind', true)->where('board.0.class', 'Sania')->where('board.0.reminders', 0)->where('board.1.reminders', 1));
});

test('handing in saves approved leave for students nobody marked', function () {
    [$ahmad, $bilal, $umar] = $this->madrasa['students'];
    $leave = owned($this->tenant, LeaveRequest::class, ['student_id' => $ahmad->id, 'from_date' => '2026-03-10', 'to_date' => '2026-03-10', 'reason' => 'Unwell', 'status' => 'approved']);
    openAs($this->teacher, $this->tenant)->post('/teacher/attendance/register', marks([[$bilal, 'present'], [$umar, 'present']], ['submit' => true, 'class_id' => $this->madrasa['class']->id]))
        ->assertSessionHasNoErrors();
    expect(Attendance::withoutGlobalScopes()->where('student_id', $ahmad->id)->sole())->status->toBe('leave')->leave_request_id->toBe($leave->id)->source->toBe('submission');
});

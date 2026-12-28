<?php

use App\Jobs\SendAttendanceReports;
use App\Mail\AttendanceReportReady;
use App\Models\Attendance;
use App\Models\AttendanceAlertLog;
use App\Models\Branch;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\Tenant;
use App\Services\Attendance\ParentReports;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Http::preventStrayRequests();
    config(['services.whatsapp_cloud' => ['phone_number_id' => '1', 'access_token' => 'test', 'template' => 'attendance', 'report_template' => 'attendance_report', 'language' => 'en', 'report_language' => 'en', 'api_version' => 'v1']]);
    // Tuesday 10 March 2026; Friday is off, so this week is the 7th to the 13th.
    $this->madrasa = attendanceMadrasa(settings: ['working_days' => [6, 0, 1, 2, 3, 4]]);
    [$this->ahmad, $this->bilal, $this->umar] = $this->madrasa['students'];
    $this->parent = member($this->madrasa['tenant'], Tenant::ROLE_PARENT);
    $guardian = fn (Student $student, array $more = []) => owned($this->madrasa['tenant'], StudentGuardian::class, ['student_id' => $student->id, 'name' => 'Father', 'relationship' => 'father', 'phone' => '03001234567', 'email' => 'father@example.com', 'can_receive_attendance_alerts' => true, 'is_primary' => true, ...$more]);
    $guardian($this->ahmad, ['user_id' => $this->parent->id]);
    $guardian($this->bilal);
    $this->rules = fn (array $settings) => $this->madrasa['tenant']->forceFill(['attendance_alert_settings' => $settings])->save();
    foreach (['2026-03-07' => 'present', '2026-03-08' => 'late', '2026-03-09' => 'absent'] as $date => $status) {
        attended($this->ahmad, $date, $status, more: ['note' => 'Private remark of the teacher']);
    }
    attended($this->ahmad, '2026-03-09', 'present', 'evening');
    attended($this->bilal, '2026-03-08', 'present');
    attended($this->bilal, '2026-03-02', 'absent');
    $this->asOwner = fn () => openAs($this->madrasa['owner'], $this->madrasa['tenant']);
    $this->logs = fn () => AttendanceAlertLog::withoutGlobalScopes()->orderBy('id')->get();
    $this->link = fn (Student $student, string $kind = 'week', string $from = '2026-03-07'): string => app(ParentReports::class)->link($student, $kind, $from);
});

test('the office sees the week and the month of every student, counted from the same records', function () {
    ($this->asOwner)()->get('/admin/attendance/parent-reports')->assertOk()->assertInertia(fn (Assert $page) => $page->component('attendance/parent-reports')
        ->where('period', ['kind' => 'week', 'from' => '2026-03-07', 'to' => '2026-03-13', 'until' => '2026-03-10', 'before' => '2026-02-28', 'after' => null])
        ->where('summary', ['students' => 4, 'withMarks' => 2, 'percentage' => 80, 'sent' => 0])
        ->where('students.data.0.name', 'Ahmad')->where('students.data.0.counts', ['absent' => 1, 'late' => 1, 'present' => 2])->where('students.data.0.percentage', 75)
        ->where('students.data.0.whatsapp', '923001234567')->where('students.data.0.status', null)
        ->where('students.data.2.name', 'Umar')->where('students.data.2.percentage', null)->where('students.data.2.link', null)
        ->where('canSend', true)->where('automatic', ['week' => false, 'month' => false]));
    $this->get('/admin/attendance/parent-reports?kind=month&from=2026-03-01&search=Bilal')->assertInertia(fn (Assert $page) => $page
        ->where('period.to', '2026-03-31')->has('students.data', 1)->where('students.data.0.percentage', 50));
    // The week before, and never a week that has not begun.
    $this->get('/admin/attendance/parent-reports?from=2026-03-02')->assertInertia(fn (Assert $page) => $page->where('period.from', '2026-02-28')->where('period.after', '2026-03-07')->where('summary.withMarks', 1));
    $this->get('/admin/attendance/parent-reports?from=2026-04-02')->assertInertia(fn (Assert $page) => $page->where('period.from', '2026-03-07'));
});

test('teachers read and print the reports of their classes without the numbers of parents, and send nothing', function () {
    openAs($this->madrasa['teacher'], $this->madrasa['tenant'])->get('/teacher/attendance/parent-reports')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('students.data', 3)->where('canSend', false)->where('canChoose', false)
        ->where('students.data.0.whatsapp', null)->where('students.data.0.link', null)->where('students.data.0.status', null)->where('students.data.0.why', null));
    $this->get('/teacher/attendance/parent-reports/print?student='.$this->ahmad->id)->assertOk()->assertSee('Ahmad');
    $this->get('/teacher/attendance/parent-reports/print?student='.$this->madrasa['stranger']->id)->assertNotFound();
    $this->post('/admin/attendance/parent-reports/send')->assertForbidden();
    expect(($this->logs)())->toHaveCount(0);
});

test('a branch admin sees and sends only the reports of the own branch', function () {
    $tenant = $this->madrasa['tenant'];
    $branch = Branch::factory()->create(['tenant_id' => $tenant->id]);
    $class = owned($tenant, MadrasaClass::class, ['name' => 'Branch class', 'type' => 'general', 'session' => '2026', 'is_active' => true, 'branch_id' => $branch->id]);
    $here = owned($tenant, Student::class, ['name' => 'Here', 'class_id' => $class->id, 'status' => 'active', 'branch_id' => $branch->id]);
    attended($here, '2026-03-09', 'present');
    openAs(member($tenant, Tenant::ROLE_BRANCH_ADMIN, $branch), $tenant)->get('/admin/attendance/parent-reports')
        ->assertInertia(fn (Assert $page) => $page->has('students.data', 1)->where('students.data.0.name', 'Here')->where('summary.students', 1));
    $this->post('/admin/attendance/parent-reports/send', ['student' => $this->ahmad->id])->assertNotFound();
    $this->get('/admin/attendance/parent-reports/print?student='.$this->ahmad->id)->assertNotFound();
    $this->post('/admin/attendance/parent-reports/send')->assertSessionHasNoErrors();
    expect(($this->logs)()->pluck('student_id')->all())->toBe([$here->id]);
});

test('sending to all goes once to each, and one report can be sent again', function () {
    $url = '/admin/attendance/parent-reports/send?kind=week&from=2026-03-07';
    ($this->asOwner)()->post($url)->assertSessionHasNoErrors()->assertSessionHas('success');
    $logs = ($this->logs)()->keyBy('student_id');
    // Umar has no mark and gets nothing. Bilal's father has no account, and the app is the only way chosen.
    expect($logs->keys()->all())->toBe([$this->ahmad->id, $this->bilal->id])
        ->and($logs[$this->ahmad->id])->status->toBe('sent')->alert_type->toBe('report_week')
        ->and($logs[$this->bilal->id]->status)->not->toBe('sent')
        ->and(DB::table('notifications')->where('notifiable_id', $this->parent->id)->count())->toBe(1);
    $this->get('/admin/attendance/parent-reports')->assertInertia(fn (Assert $page) => $page->where('summary.sent', 1)->where('students.data.0.status', 'sent')->where('students.data.0.why', null)
        ->where('students.data.1.name', 'Bilal')->where('students.data.1.status', 'skipped')->where('students.data.1.why', 'no_account'));

    $this->post($url.'&search=Ahmad')->assertUnprocessable();
    expect(DB::table('notifications')->where('notifiable_id', $this->parent->id)->count())->toBe(1);
    $this->post($url, ['student' => $this->ahmad->id])->assertSessionHasNoErrors();
    expect(DB::table('notifications')->where('notifiable_id', $this->parent->id)->count())->toBe(2)->and(($this->logs)())->toHaveCount(2);

    $this->post($url, ['student' => $this->umar->id])->assertUnprocessable();
    $foreign = attendanceMadrasa('Other Madrasa')['students'][0];
    ($this->asOwner)()->post($url, ['student' => $foreign->id])->assertNotFound();
    ($this->rules)(['app_enabled' => false]);
    $this->post($url)->assertUnprocessable();
});

test('the report goes by email and whatsapp with a link that opens it', function () {
    ($this->rules)(['app_enabled' => true, 'email_enabled' => true, 'whatsapp_enabled' => true]);
    Mail::fake();
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => []])]);
    ($this->asOwner)()->post('/admin/attendance/parent-reports/send?kind=week', ['student' => $this->ahmad->id])->assertSessionHasNoErrors();
    expect(($this->logs)()->sole()->status)->toBe('sent');
    Mail::assertSent(AttendanceReportReady::class, fn (AttendanceReportReady $mail): bool => $mail->hasTo('father@example.com') && $mail->rate === 75.0 && str_contains($mail->render(), 'attendance-report/'.$this->ahmad->id));
    Http::assertSent(function (Request $request): bool {
        $texts = array_column($request['template']['components'][0]['parameters'], 'text');

        return $request['template']['name'] === 'attendance_report' && count($texts) === 2 && str_contains($texts[1], 'signature=');
    });

    // Without a template of its own a report does not go by WhatsApp, and says so.
    config(['services.whatsapp_cloud.report_template' => null]);
    $this->post('/admin/attendance/parent-reports/send?kind=month', ['student' => $this->ahmad->id])->assertSessionHasNoErrors();
    expect(($this->logs)()->last())->status->toBe('partial')->and(($this->logs)()->last()->delivery_results['whatsapp']['detail'])->toBe('not_set_up');
});

test('only the signed link opens a report without an account, for that student and until it expires', function () {
    $link = ($this->link)($this->ahmad);
    $this->get($link)->assertOk()->assertSee('Ahmad')->assertSee('75%')->assertDontSee('Private remark of the teacher')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $this->get(str_replace("attendance-report/{$this->ahmad->id}/", "attendance-report/{$this->bilal->id}/", $link))->assertForbidden();
    $this->get(strtok($link, '?'))->assertForbidden();
    DB::table('students')->where('id', $this->ahmad->id)->update(['status' => 'inactive']);
    $this->get($link)->assertNotFound();
    DB::table('students')->where('id', $this->ahmad->id)->update(['status' => 'active']);
    $this->travel(61)->days();
    $this->get($link)->assertForbidden();
});

test('a parent opens the report of the own child and of nobody else', function () {
    openAs($this->parent, $this->madrasa['tenant'])->get("/parent/children/{$this->ahmad->id}/attendance-report?kind=month")->assertOk()->assertSee('Ahmad')->assertSee('March 2026');
    $this->get("/parent/children/{$this->bilal->id}/attendance-report?kind=month")->assertNotFound();
    $this->get("/parent/children/{$this->ahmad->id}/attendance-report?kind=decade")->assertSessionHasErrors('kind');
    $this->get('/admin/attendance/parent-reports')->assertForbidden();
});

test('the news of a parent leads to the report, and only to that of an own child', function () {
    ($this->asOwner)()->post('/admin/attendance/parent-reports/send?kind=week', ['student' => $this->ahmad->id])->assertSessionHasNoErrors();
    $url = "/parent/children/{$this->ahmad->id}/attendance-report?kind=week&from=2026-03-07";
    openAs($this->parent, $this->madrasa['tenant'])->get('/parent/dashboard')->assertInertia(fn (Assert $page) => $page->has('news', 1)
        ->where('news.0.message', 'Attendance of Ahmad for 7 March 2026 – 10 March 2026: 75%. Present 2, late 1, absent 1, leave 0.')
        ->where('news.0.report', $url));
    $this->get($url)->assertOk()->assertSee('75%');
    // Somebody else's child in the same message opens nothing.
    StudentGuardian::withoutGlobalScopes()->where('student_id', $this->ahmad->id)->toBase()->update(['user_id' => null]);
    $this->get('/parent/dashboard')->assertInertia(fn (Assert $page) => $page->where('news', fn ($news) => collect($news)->whereNotNull('report')->isEmpty()));
});

test('the sheet shows every session, days off and the change since the week before', function () {
    attended($this->ahmad, '2026-03-02', 'absent');
    ($this->asOwner)()->get('/admin/attendance/parent-reports/print?kind=week&from=2026-03-07&student='.$this->ahmad->id)->assertOk()
        ->assertSeeInOrder(['Weekly attendance report', 'Ahmad', '75%', 'Morning', 'Evening', 'Saturday', 'Friday', 'Day off'])->assertSee('+75')->assertDontSee('Bilal');
    $this->get('/admin/attendance/parent-reports/print?kind=week&from=2026-03-07')->assertOk()->assertSee('Ahmad')->assertSee('Bilal')->assertDontSee('Umar')->assertSee('MashaAllah');
    $this->get('/admin/attendance/parent-reports/print?kind=month&from=2025-01-01')->assertNotFound();
});

test('chosen reports go out by themselves once, on the morning after the week or month', function () {
    $run = fn (string $time) => tap($this->travelTo(CarbonImmutable::parse($time, 'Asia/Karachi')), fn () => (new SendAttendanceReports)->handle());
    $run('2026-03-14 09:00');
    expect(($this->logs)())->toHaveCount(0);

    ($this->rules)(['report_weekly' => true, 'enabled' => false]);
    $run('2026-03-14 07:30');
    expect(($this->logs)())->toHaveCount(0);
    foreach (['2026-03-14 08:00', '2026-03-14 09:00', '2026-03-15 08:00'] as $time) {
        $run($time);
    }
    expect(($this->logs)()->pluck('event_key')->unique()->all())->toBe(['report_week:2026-03-07:2026-03-13'])->and(($this->logs)())->toHaveCount(2)
        ->and(DB::table('notifications')->where('notifiable_id', $this->parent->id)->count())->toBe(1);

    // A server that was off too long does not send old news.
    AttendanceAlertLog::withoutGlobalScopes()->delete();
    $run('2026-03-19 09:00');
    expect(($this->logs)())->toHaveCount(0);

    ($this->rules)(['report_monthly' => true]);
    $run('2026-04-01 08:00');
    expect(($this->logs)()->pluck('alert_type')->unique()->all())->toBe(['report_month'])->and(Attendance::withoutGlobalScopes()->count())->toBe(6);
});

<?php

use App\Models\Branch;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\StudentSection;
use App\Models\Tenant;
use App\Services\Academics\TeacherRoles;
use App\Services\Attendance\ParentReports;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->madrasa = attendanceMadrasa(settings: ['working_days' => [6, 0, 1, 2, 3, 4]]);
    ['tenant' => $this->tenant, 'owner' => $this->owner, 'teacher' => $this->teacher, 'class' => $this->class] = $this->madrasa;
    [$this->ahmad, $this->bilal, $this->umar] = $this->madrasa['students'];
    foreach (['2026-03-07' => 'present', '2026-03-08' => 'absent', '2026-03-09' => 'absent'] as $date => $status) {
        attended($this->ahmad, $date, $status);
        attended($this->bilal, $date, 'present');
    }
    attended($this->ahmad, '2026-02-10', 'present');
    attended($this->madrasa['stranger'], '2026-03-08', 'absent');
    $this->parent = member($this->tenant, Tenant::ROLE_PARENT);
    owned($this->tenant, StudentGuardian::class, ['student_id' => $this->ahmad->id, 'user_id' => $this->parent->id, 'name' => 'Father', 'relationship' => 'father']);
    $this->url = "/attendance/class-report?class={$this->class->id}";
});

test('the report of a class compares its students and lists the absences', function () {
    openAs($this->owner, $this->tenant)->get("/admin{$this->url}&kind=month")->assertOk()->assertInertia(fn (Assert $page) => $page->component('attendance/class-report')
        ->where('period.from', '2026-03-01')->has('report.rows', 3)->where('report.total.marked', 6)
        ->where('report.absences', fn ($rows): bool => collect($rows)->pluck('name')->unique()->values()->all() === ['Ahmad'])
        ->where('report.rows', fn ($rows): bool => collect($rows)->pluck('counts.present', 'name')->all() === ['Ahmad' => 1, 'Bilal' => 3, 'Umar' => 0])
        ->where('share', fn (string $text): bool => str_contains($text, 'Ula') && ! str_contains($text, 'Ahmad') && ! str_contains($text, 'Bilal')));
    $this->get("/admin{$this->url}&kind=year&from=2026-01-01")->assertInertia(fn (Assert $page) => $page->where('report.by_month', true)->where('report.total.marked', 7)->has('report.trend', 2));
    $this->get("/admin{$this->url}&kind=custom&from=2026-03-08&to=2026-03-08")->assertInertia(fn (Assert $page) => $page->where('report.total.marked', 2)->where('period.to', '2026-03-08'));
    // Without an end it goes up to today, and never further.
    foreach (['', '&to=2027-01-01'] as $end) {
        $this->get("/admin{$this->url}&kind=custom&from=2026-03-08{$end}")->assertInertia(fn (Assert $page) => $page->where('period.to', '2026-03-10'));
    }
    $this->get('/admin/attendance/class-report')->assertOk()->assertInertia(fn (Assert $page) => $page->where('report', null));
});

test('the class report comes as a file', function () {
    $file = openAs($this->owner, $this->tenant)->get(str_replace('class-report?', 'class-report/pdf?', "/admin{$this->url}&kind=month"))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($file->getContent())->toStartWith('%PDF-')->and($file->headers->get('Content-Disposition'))->toContain('attendance-ula')->not->toContain('.pdf.pdf')->not->toContain('-pdf');
    $this->get(str_replace('class-report?', 'class-report/pdf?', "/admin{$this->url}&kind=custom&from=2025-01-01&to=2025-01-31"))->assertNotFound();
});

test('teachers see only their classes and sections, families see none', function () {
    openAs($this->teacher, $this->tenant)->get("/teacher{$this->url}")->assertOk();
    $this->get("/teacher/attendance/class-report?class={$this->madrasa['other']->id}")->assertNotFound();
    $this->get("/teacher/attendance/class-report/pdf?class={$this->madrasa['other']->id}")->assertNotFound();
    $this->get("/admin{$this->url}")->assertForbidden();
    openAs($this->parent, $this->tenant)->get("/teacher{$this->url}")->assertForbidden();
    $this->get("/admin{$this->url}")->assertForbidden();

    $section = fn (string $name): StudentSection => owned($this->tenant, StudentSection::class, ['class_id' => $this->madrasa['other']->id, 'name' => $name, 'is_active' => true]);
    [$mine, $theirs] = [$section('A'), $section('B')];
    app(TeacherRoles::class)->set('section_teacher', $mine->class_id, $mine->id, null, $this->teacher->id, $this->owner);
    foreach ([['Mine', $mine], ['Not mine', $theirs]] as [$name, $place]) {
        owned($this->tenant, Student::class, ['name' => $name, 'class_id' => $this->madrasa['other']->id, 'section_id' => $place->id, 'status' => 'active']);
    }
    openAs($this->teacher, $this->tenant)->get("/teacher/attendance/class-report?class={$this->madrasa['other']->id}")
        ->assertInertia(fn (Assert $page) => $page->has('report.rows', 1)->where('report.rows.0.name', 'Mine'));
    $this->get("/teacher/attendance/class-report?class={$this->madrasa['other']->id}&section={$theirs->id}")->assertNotFound();
});

test('a branch and a madrasa stay with their own classes', function () {
    [$here, $there] = [Branch::factory()->create(['tenant_id' => $this->tenant->id]), Branch::factory()->create(['tenant_id' => $this->tenant->id])];
    $class = owned($this->tenant, MadrasaClass::class, ['name' => 'There', 'type' => 'general', 'session' => '2026', 'is_active' => true, 'branch_id' => $there->id]);
    openAs(member($this->tenant, Tenant::ROLE_BRANCH_ADMIN, $here), $this->tenant)->get("/admin/attendance/class-report?class={$class->id}")->assertNotFound();
    $other = attendanceMadrasa('Other Madrasa');
    openAs($other['owner'], $other['tenant'])->get("/admin{$this->url}")->assertNotFound();
});

test('a parent has the week, month, year and own dates of the child, on paper and as a file', function () {
    $url = "/parent/children/{$this->ahmad->id}";
    openAs($this->parent, $this->tenant)->get("{$url}?view=attendance&kind=year")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('report.period.from', '2026-01-01')->where('report.counts', ['absent' => 2, 'present' => 2])->where('report.rate', 50)->has('report.months')
        ->where('report.share', fn (string $text): bool => str_contains($text, 'Ahmad') && ! str_contains($text, 'Bilal')));
    $this->get("{$url}/attendance-report?kind=year")->assertOk()->assertSee('Ahmad')->assertDontSee('Bilal');
    $this->get("{$url}/attendance-report?kind=custom&from=2026-03-08&to=2026-03-09")->assertOk()->assertSee('Ahmad');
    $file = $this->get("{$url}/attendance-report?kind=month&format=pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($file->getContent())->toStartWith('%PDF-')->and($file->headers->get('Content-Disposition'))->not->toContain('-pdf');
    foreach (['', '&format=pdf'] as $format) {
        $this->get("/parent/children/{$this->bilal->id}/attendance-report?kind=month{$format}")->assertNotFound();
    }
});

test('a student has the own report and no other', function () {
    $user = member($this->tenant, Tenant::ROLE_STUDENT);
    $this->ahmad->forceFill(['user_id' => $user->id])->saveQuietly();
    openAs($user, $this->tenant)->get('/student/attendance?kind=month')->assertOk()->assertInertia(fn (Assert $page) => $page->where('report.counts', ['absent' => 2, 'present' => 1]));
    $this->get("/student/attendance-report?kind=month&student={$this->bilal->id}")->assertOk()->assertSee('Ahmad')->assertDontSee('Bilal');
    $this->get('/student/attendance-report?kind=month&format=pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get("/parent/children/{$this->ahmad->id}/attendance-report?kind=month")->assertForbidden();
    openAs(member($this->tenant, Tenant::ROLE_STUDENT), $this->tenant)->get('/student/attendance-report?kind=month')->assertNotFound();
    openAs($this->teacher, $this->tenant)->get('/student/attendance-report?kind=month')->assertForbidden();
});

test('a shared link opens its own report only, also as a file', function () {
    $link = app(ParentReports::class)->link($this->ahmad, 'custom', '2026-03-07', '2026-03-09');
    $this->get($link)->assertOk()->assertSee('Ahmad')->assertDontSee('Bilal');
    $this->get("{$link}&format=pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get(str_replace("/{$this->ahmad->id}/", "/{$this->bilal->id}/", $link))->assertForbidden();
    $this->get(str_replace('2026-03-09', '2026-03-10', $link))->assertForbidden();
});

test('history can be narrowed to one status', function () {
    openAs($this->owner, $this->tenant)->get('/admin/attendance/reports?report=history&from=2026-03-01&to=2026-03-10&status=absent')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('filters.status', 'absent')->has('rows.data', 3));
    $this->get('/admin/attendance/reports?report=history&from=2026-03-01&to=2026-03-10&status=nonsense')->assertInertia(fn (Assert $page) => $page->where('filters.status', ''));
});

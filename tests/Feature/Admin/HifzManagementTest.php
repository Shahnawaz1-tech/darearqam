<?php

use App\Models\Branch;
use App\Models\HifzLog;
use App\Models\Madrasa;
use App\Models\Student;
use App\Models\StudentHifzEnrollment;
use App\Models\StudentHifzMonthlySummary;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Inertia\Testing\AssertableInertia as Assert;

function hifzManagementTenant(User $user): Tenant
{
    $tenant = Tenant::create(['name' => 'Hifz Management Madrasa']);
    $tenant->users()->attach($user->id, ['role' => Tenant::ROLE_OWNER]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    return $tenant;
}

test('hifz log stores page details and does not count entries marked not done', function () {
    $admin = User::factory()->create();
    $tenant = hifzManagementTenant($admin);
    $student = Student::create(['name' => 'Hifz Student', 'gender' => 'male', 'status' => 'active']);
    StudentHifzEnrollment::create(['student_id' => $student->id, 'hifz_program' => true]);
    $spoofedTeacher = User::factory()->create();

    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.students.hifz.logs.store', $student), [
            'date' => '2026-12-08', 'type' => 'sabaq', 'para' => 1,
            'page_from' => 1, 'page_to' => 2, 'line_from' => 1, 'line_to' => 5,
            'total_lines' => 10, 'mistakes' => 2, 'prompts' => 1,
            'status' => 'not_done', 'not_done_reason' => 'Absent', 'teacher_id' => $spoofedTeacher->id,
        ])->assertRedirect()->assertSessionHasNoErrors();

    $log = HifzLog::firstOrFail();
    expect($log->status)->toBe('not_done')
        ->and($log->page_from)->toBe(1)
        ->and($log->teacher_id)->toBe($admin->id)
        ->and(StudentHifzMonthlySummary::count())->toBe(0);

    foreach ([['page_from' => 3, 'page_to' => 4], ['page_from' => 5, 'page_to' => 6]] as $pages) {
        $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
            ->post(route('admin.students.hifz.logs.store', $student), [
                'date' => '2026-12-08', 'type' => 'manzil', ...$pages,
            ])->assertRedirect()->assertSessionHasNoErrors();
    }
    expect(HifzLog::where('type', 'manzil')->count())->toBe(2);
});

test('branch admins cannot assign a Hifz teacher from another branch', function () {
    $branchAdmin = User::factory()->create();
    $tenant = Tenant::create(['name' => 'Hifz Branch Assignment']);
    $tenant->users()->attach($branchAdmin->id, ['role' => Tenant::ROLE_BRANCH_ADMIN]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    $madrasa = Madrasa::factory()->create();
    $branchA = Branch::factory()->create(['madrasa_id' => $madrasa->id, 'tenant_id' => $tenant->id, 'name' => 'Hifz Branch A']);
    $branchB = Branch::factory()->create(['madrasa_id' => $madrasa->id, 'tenant_id' => $tenant->id, 'name' => 'Hifz Branch B']);
    giveBranch($branchAdmin, $branchA);
    $teacher = User::factory()->create();
    $tenant->users()->attach($teacher->id, ['role' => Tenant::ROLE_STAFF, 'branch_id' => $branchB->id]);
    $student = Student::create([
        'name' => 'Hifz Branch Student', 'gender' => 'male', 'status' => 'active', 'branch_id' => $branchA->id,
    ]);

    $this->actingAs($branchAdmin)->withSession(['current_tenant_id' => $tenant->id])
        ->patch(route('admin.students.hifz.enrollment', $student), [
            'hifz_program' => true,
            'nazra_program' => false,
            'assigned_hifz_teacher_id' => $teacher->id,
        ])->assertSessionHasErrors('assigned_hifz_teacher_id');

    $this->assertDatabaseMissing('student_hifz_enrollments', ['tenant_id' => $tenant->id, 'student_id' => $student->id]);
});

test('only tenant owners and admins can change hifz settings', function () {
    $owner = User::factory()->create();
    $teacher = User::factory()->create();
    $tenant = hifzManagementTenant($owner);
    $tenant->users()->attach($teacher->id, ['role' => Tenant::ROLE_STAFF]);
    $payload = [
        'lines_per_page' => 16,
        'sabqi_window_days' => 7,
        'grade_thresholds' => ['excellent' => 90, 'good' => 70],
    ];

    $this->actingAs($teacher)->withSession(['current_tenant_id' => $tenant->id])
        ->patch(route('admin.hifz.settings.update'), $payload)->assertForbidden();
    $this->actingAs($owner)->withSession(['current_tenant_id' => $tenant->id])
        ->patch(route('admin.hifz.settings.update'), $payload)->assertRedirect()->assertSessionHasNoErrors();

    expect($tenant->fresh()->hifz_settings['lines_per_page'])->toBe(16);
});

test('admin can review monthly Hifz summaries and download a CSV', function () {
    $admin = User::factory()->create();
    $tenant = hifzManagementTenant($admin);
    $student = Student::create(['name' => 'Report Student', 'roll_number' => 'R-01', 'gender' => 'male', 'status' => 'active']);
    StudentHifzEnrollment::create(['student_id' => $student->id, 'hifz_program' => true]);
    HifzLog::create([
        'student_id' => $student->id, 'date' => '2026-12-03', 'type' => 'sabaq',
        'from_ref' => 'p1', 'to_ref' => 'p2', 'status' => 'completed', 'grade' => 'needs_work',
    ]);

    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.hifz.index', ['month' => '2026-12']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('admin/hifz-report')
        ->where('students.0.name', 'Report Student')
        ->where('students.0.sabaq', 1)
        ->where('students.0.at_risk', true));

    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.hifz.export', ['month' => '2026-12']))
        ->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
});

test('the Hifz report opens on the month of the madrasa and counts only the chosen month', function () {
    $admin = User::factory()->create();
    $tenant = hifzManagementTenant($admin);
    $student = Student::create(['name' => 'Month Student', 'gender' => 'male', 'status' => 'active']);
    StudentHifzEnrollment::create(['student_id' => $student->id, 'hifz_program' => true]);
    foreach (['2026-11-29', '2026-11-30', '2026-12-01'] as $date) {
        HifzLog::create([
            'student_id' => $student->id, 'date' => $date, 'type' => 'sabaq',
            'from_ref' => 'p1', 'to_ref' => 'p2', 'status' => 'completed', 'grade' => 'good',
        ]);
    }
    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id]);

    // Already the first of December in Karachi, still November on the server.
    $this->travelTo(CarbonImmutable::parse('2026-11-30 20:30:00', 'UTC'));
    $this->get(route('admin.hifz.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('month', '2026-12')->where('students.0.sabaq', 1));
    $this->get(route('admin.hifz.index', ['month' => '2026-11']))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('month', '2026-11')->where('students.0.sabaq', 2));
    $this->get(route('admin.hifz.index', ['month' => 'November']))->assertSessionHasErrors('month');
});

test('a student who is in neither program is not in the Hifz report', function () {
    $admin = User::factory()->create();
    $tenant = hifzManagementTenant($admin);
    Student::create(['name' => 'Never Enrolled', 'gender' => 'male', 'status' => 'active']);
    $left = Student::create(['name' => 'Taken Out', 'gender' => 'male', 'status' => 'active']);
    StudentHifzEnrollment::create(['student_id' => $left->id, 'hifz_program' => false, 'nazra_program' => false]);
    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id]);

    $this->get(route('admin.hifz.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('students', 0)->where('canEditSettings', true));

    $this->patch(route('admin.students.hifz.enrollment', $left), ['hifz_program' => false, 'nazra_program' => true])
        ->assertSessionHasNoErrors();
    $this->get(route('admin.hifz.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('students', 1)->where('students.0.name', 'Taken Out'));
});

test('the score for Good must stay below the score for Excellent', function () {
    $owner = User::factory()->create();
    $tenant = hifzManagementTenant($owner);

    $this->actingAs($owner)->withSession(['current_tenant_id' => $tenant->id])
        ->patch(route('admin.hifz.settings.update'), [
            'lines_per_page' => 15, 'sabqi_window_days' => 7,
            'grade_thresholds' => ['excellent' => 70, 'good' => 70],
        ])->assertSessionHasErrors(['grade_thresholds.good' => 'The score for Good must be lower than the score for Excellent.']);

    expect($tenant->fresh()->hifz_settings)->toBeNull();
});

test('Hifz report and export respect branch scope and reject foreign student log writes', function () {
    $branchAdmin = User::factory()->create();
    $owner = User::factory()->create();
    $tenant = Tenant::create(['name' => 'Hifz Branch Report Tenant']);
    $tenant->users()->attach($branchAdmin->id, ['role' => Tenant::ROLE_BRANCH_ADMIN]);
    $tenant->users()->attach($owner->id, ['role' => Tenant::ROLE_OWNER]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    $madrasa = Madrasa::factory()->create();
    $branchA = Branch::factory()->create(['madrasa_id' => $madrasa->id, 'tenant_id' => $tenant->id, 'name' => 'Hifz Report A']);
    $branchB = Branch::factory()->create(['madrasa_id' => $madrasa->id, 'tenant_id' => $tenant->id, 'name' => 'Hifz Report B']);
    giveBranch($branchAdmin, $branchA);
    $studentA = Student::create(['name' => 'Hifz Branch A Student', 'gender' => 'male', 'status' => 'active', 'branch_id' => $branchA->id]);
    $studentB = Student::create(['name' => 'Hifz Branch B Secret', 'gender' => 'female', 'status' => 'active', 'branch_id' => $branchB->id]);
    foreach ([$studentA, $studentB] as $student) {
        StudentHifzEnrollment::create(['student_id' => $student->id, 'hifz_program' => true]);
        HifzLog::create([
            'student_id' => $student->id, 'branch_id' => $student->branch_id,
            'date' => '2026-12-03', 'type' => 'sabaq', 'from_ref' => 'p1', 'to_ref' => 'p2',
            'status' => 'completed', 'grade' => 'good',
        ]);
    }
    $otherTenant = Tenant::create(['name' => 'Foreign Hifz Export Tenant']);
    app(TenantContext::class)->initialize(new Collection([$otherTenant]), $otherTenant);
    $foreignStudent = Student::create(['name' => 'Foreign Tenant Hifz Secret', 'gender' => 'female', 'status' => 'active']);
    StudentHifzEnrollment::create(['student_id' => $foreignStudent->id, 'hifz_program' => true]);
    HifzLog::create([
        'student_id' => $foreignStudent->id, 'date' => '2026-12-03', 'type' => 'sabaq',
        'from_ref' => 'p3', 'to_ref' => 'p4', 'status' => 'completed', 'grade' => 'good',
    ]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    $this->actingAs($branchAdmin)->withSession(['current_tenant_id' => $tenant->id]);
    $this->get(route('admin.hifz.index', ['month' => '2026-12']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('students', 1)->where('students.0.name', 'Hifz Branch A Student'));
    $branchCsv = $this->get(route('admin.hifz.export', ['month' => '2026-12']))->assertOk()->streamedContent();
    expect($branchCsv)->toContain('Hifz Branch A Student')->not->toContain('Hifz Branch B Secret');

    $this->post(route('admin.students.hifz.logs.store', $studentB), [
        'date' => '2026-12-04', 'type' => 'sabaq', 'para' => 2,
    ])->assertForbidden();
    $this->post(route('admin.students.hifz.logs.store', $foreignStudent->id), [
        'date' => '2026-12-04', 'type' => 'sabaq', 'para' => 2,
    ])->assertNotFound();
    expect(HifzLog::where('student_id', $studentB->id)->count())->toBe(1);

    $tenantCsv = $this->actingAs($owner)->get(route('admin.hifz.export', ['month' => '2026-12']))
        ->assertOk()->streamedContent();
    expect($tenantCsv)->toContain('Hifz Branch A Student')->toContain('Hifz Branch B Secret')
        ->not->toContain('Foreign Tenant Hifz Secret');
});

test('a refused Hifz entry says which field is wrong', function () {
    $admin = User::factory()->create();
    $tenant = hifzManagementTenant($admin);
    $student = Student::create(['name' => 'Hifz Student', 'gender' => 'male', 'status' => 'active']);
    StudentHifzEnrollment::create(['student_id' => $student->id, 'hifz_program' => true]);
    $save = fn (array $entry) => $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.students.hifz.logs.store', $student), ['date' => '2026-12-08', 'type' => 'sabaq', ...$entry]);

    $save(['status' => 'not_done'])
        ->assertSessionHasErrors(['not_done_reason' => 'Write why the lesson was not done.']);
    $save(['page_from' => 5, 'page_to' => 2])
        ->assertSessionHasErrors(['page_to' => 'The last page cannot be before the first page.']);
    $save(['line_from' => 1, 'line_to' => 16])
        ->assertRedirect()
        ->assertSessionHasErrors(['line_to' => 'A page in this madrasa has only 15 lines.'])
        ->assertSessionDoesntHaveErrors('line_from');

    expect(HifzLog::count())->toBe(0);

    $admin->forceFill(['locale' => 'ur'])->save();
    $save(['total_lines' => 999])->assertSessionHasErrors('total_lines');

    $message = session('errors')->first('total_lines');
    expect($message)->toContain('کل سطریں')->not->toContain('total lines');
});

test('a refused Hifz enrollment says which field is wrong', function () {
    $admin = User::factory()->create();
    $tenant = hifzManagementTenant($admin);
    $student = Student::create(['name' => 'Hifz Student', 'gender' => 'male', 'status' => 'active']);

    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->patch(route('admin.students.hifz.enrollment', $student), [
            'hifz_program' => true,
            'nazra_program' => false,
            'assigned_hifz_teacher_id' => User::factory()->create()->id,
            'hifz_completion_date' => '2026-12-10',
            'dastarbandi_date' => '2026-12-08',
        ])->assertSessionHasErrors([
            'assigned_hifz_teacher_id' => 'Enter the user ID of a teacher in this madrasa.',
            'dastarbandi_date' => 'The Dastarbandi date cannot be before the Hifz completion date.',
        ]);

    expect(StudentHifzEnrollment::count())->toBe(0);
});

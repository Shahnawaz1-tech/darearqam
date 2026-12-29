<?php

use App\Models\AcademicSession;
use App\Models\Branch;
use App\Models\Madrasa;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentGuardian;
use App\Models\StudentSection;
use App\Models\StudentStatusHistory;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\User;
use App\Services\StudentRollNumberGenerator;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

function createStudentCrudTenant(User $user): Tenant
{
    $tenant = Tenant::create(['name' => 'Student CRUD Madrasa']);
    $tenant->users()->attach($user->id, ['role' => Tenant::ROLE_OWNER]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    return $tenant;
}

test('admin creates a student with an admission number and status history', function () {
    $admin = User::factory()->create();
    $tenant = createStudentCrudTenant($admin);
    $class = MadrasaClass::create([
        'name' => 'Admission Class',
        'type' => 'general',
        'session' => '2026',
        'is_active' => true,
    ]);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.students.store'), [
            'name' => 'New Student',
            'father_name' => 'Student Father',
            'class_id' => $class->id,
            'gender' => 'male',
            'status' => 'active',
            'academic_year' => '2026',
            'admission_date' => '2026-11-26',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $student = Student::firstOrFail();

    expect($student->admission_number)
        ->toBe('ADM-2026-001')
        ->and($student->tenant_id)->toBe($tenant->id)
        ->and($student->created_by)->toBe($admin->id);

    expect(StudentStatusHistory::where('student_id', $student->id)->count())->toBe(1);
});

test('admission form creates an active student enrollment and portal account', function () {
    $admin = User::factory()->create();
    $tenant = createStudentCrudTenant($admin);
    $class = MadrasaClass::create([
        'name' => 'Admission Form Class',
        'type' => 'general',
        'session' => '2026-27',
        'is_active' => true,
    ]);
    $academicSession = AcademicSession::create([
        'name' => '2026-27',
        'code' => '2026-27',
        'is_active' => true,
        'is_current' => true,
    ]);
    $class->academicSessions()->attach($academicSession->id, ['tenant_id' => $tenant->id]);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.students.store'), [
            'name' => 'Admission Form Student',
            'father_name' => 'Student Father',
            'class_id' => $class->id,
            'gender' => 'female',
            'status' => 'active',
            'admission_mode' => '1',
            'admission_date' => '2026-12-07',
            'date_of_birth' => '2015-03-15',
            'phone' => '03001234567',
            'email' => 'admission-form-student@example.test',
            'guardian_phone' => '03001234567',
            'emergency_contact' => '03007654321',
            'address' => '12 School Road',
            'parent_declaration_accepted' => '1',
            'create_student_account' => '1',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.students.index'));

    $student = Student::query()->where('name', 'Admission Form Student')->firstOrFail();
    $enrollment = StudentEnrollment::query()->where('student_id', $student->id)->firstOrFail();

    expect($student->status)->toBe('active')
        ->and($student->tenant_id)->toBe($tenant->id)
        ->and($student->admission_number)->toBe('ADM-2027-001')
        ->and($student->user_id)->not->toBeNull()
        ->and($student->user->email)->toBe('admission-form-student@example.test');
    expect($tenant->users()->whereKey($student->user_id)->firstOrFail()->pivot->role)
        ->toBe(Tenant::ROLE_STUDENT);
    expect(StudentGuardian::query()->where('student_id', $student->id)->count())->toBe(1)
        ->and(StudentGuardian::query()->where('student_id', $student->id)->value('phone'))
        ->toBe('03001234567');
    expect($student->academic_session_id)->toBe($academicSession->id)
        ->and($student->roll_number)->toMatch('/^[A-Z]-[0-9]{3,}$/');

    expect($enrollment->class_id)->toBe($class->id)
        ->and($enrollment->academic_year)->toBe('2026-27')
        ->and($enrollment->status)->toBe('active');
});

test('admission requires a current academic session and guides administrators to setup', function () {
    $admin = User::factory()->create();
    $tenant = createStudentCrudTenant($admin);
    $class = MadrasaClass::create([
        'name' => 'No Session Class',
        'type' => 'general',
        'session' => 'legacy',
        'is_active' => true,
    ]);

    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.admission.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('currentAcademicSessionId', null)->where('admissionReady', false));

    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.students.store'), [
            'name' => 'Missing Setup Student', 'father_name' => 'Guardian', 'class_id' => $class->id,
            'gender' => 'male', 'status' => 'active', 'admission_mode' => '1',
            'admission_date' => '2026-12-07', 'date_of_birth' => '2015-03-15',
            'phone' => '03001234567', 'emergency_contact' => '03007654321', 'address' => 'School Road',
            'parent_declaration_accepted' => '1',
        ])->assertSessionHasErrors(['academic_session_id']);
});

test('admission rejects invalid and duplicate student login emails', function () {
    $admin = User::factory()->create();
    $tenant = createStudentCrudTenant($admin);
    $session = AcademicSession::create([
        'name' => '2026-27',
        'code' => '2026-27',
        'is_active' => true,
        'is_current' => true,
    ]);
    $class = MadrasaClass::create([
        'name' => 'Email Admission Class',
        'type' => 'general',
        'session' => '2026-27',
        'academic_session_id' => $session->id,
        'is_active' => true,
    ]);
    $base = [
        'name' => 'Email Admission Student',
        'father_name' => 'Guardian',
        'class_id' => $class->id,
        'academic_session_id' => $session->id,
        'gender' => 'male',
        'status' => 'active',
        'admission_mode' => '1',
        'admission_date' => '2026-12-07',
        'date_of_birth' => '2015-03-15',
        'address' => 'School Road',
        'create_student_account' => '1',
    ];

    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.students.store'), [
            ...$base,
            'email' => 'not-an-email',
        ])
        ->assertSessionHasErrors('email');

    User::factory()->create(['email' => 'existing@example.test']);
    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.students.store'), [
            ...$base,
            'email' => 'existing@example.test',
        ])
        ->assertSessionHasErrors('email');

    expect(Student::query()->where('name', 'Email Admission Student')->exists())
        ->toBeFalse();
});

test('a student without an email is admitted without a login and gets one when an email is added', function () {
    Mail::fake();
    $admin = User::factory()->create();
    $tenant = createStudentCrudTenant($admin);
    $session = AcademicSession::create(['name' => '2026-27', 'code' => '2026-27', 'is_active' => true, 'is_current' => true]);
    $class = MadrasaClass::create([
        'name' => 'No Email Class', 'type' => 'general', 'session' => '2026-27',
        'academic_session_id' => $session->id, 'is_active' => true,
    ]);
    // The form always sends the login option; without an email it must not matter.
    $form = [
        'name' => 'No Email Student', 'father_name' => 'Guardian', 'class_id' => $class->id,
        'academic_session_id' => $session->id, 'gender' => 'male', 'status' => 'active',
        'admission_mode' => '1', 'admission_date' => '2026-12-07', 'date_of_birth' => '2015-03-15',
        'address' => 'School Road', 'email' => ' ', 'create_student_account' => '1',
    ];
    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id]);

    $this->post(route('admin.students.store'), $form)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.students.index'));
    $student = Student::query()->where('name', 'No Email Student')->sole();
    expect($student->only(['status', 'email', 'user_id']))->toBe(['status' => 'active', 'email' => null, 'user_id' => null])
        ->and(StudentEnrollment::query()->where('student_id', $student->id)->where('status', 'active')->count())->toBe(1)
        ->and(User::query()->count())->toBe(1);

    $this->patch(route('admin.students.update', $student), [...$form, 'father_name' => 'Corrected Name'])->assertSessionHasNoErrors();
    expect($student->refresh()->father_name)->toBe('Corrected Name')->and($student->user_id)->toBeNull();
    Mail::assertNothingOutgoing();

    $this->patch(route('admin.students.update', $student), [...$form, 'email' => 'wrong'])->assertSessionHasErrors('email');
    $this->patch(route('admin.students.update', $student), [...$form, 'email' => $admin->email])->assertSessionHasErrors('email');
    expect($student->refresh()->user_id)->toBeNull();

    $this->patch(route('admin.students.update', $student), [...$form, 'email' => 'Later@Example.test'])->assertSessionHasNoErrors();
    expect($student->refresh()->user?->email)->toBe('later@example.test')
        ->and($tenant->users()->whereKey($student->user_id)->sole()->pivot->role)->toBe(Tenant::ROLE_STUDENT);

    // Outside the admission form the login is a tick box, and ticking it still needs an email.
    $this->post(route('admin.students.store'), [
        'name' => 'Ticked Student', 'gender' => 'male', 'status' => 'active', 'create_student_account' => '1',
    ])->assertSessionHasErrors('email');
});

test('admission form is ready when the current active session window and class are configured', function () {
    $admin = User::factory()->create();
    $tenant = createStudentCrudTenant($admin);
    $this->travelTo('2026-12-11 12:00:00');
    $session = AcademicSession::create([
        'name' => '2026-27',
        'code' => '2026-27',
        'admissions_open_at' => '2026-12-01',
        'admissions_close_at' => '2026-12-31',
        'is_active' => true,
        'is_current' => true,
    ]);
    MadrasaClass::create([
        'name' => 'Admission Class',
        'type' => 'general',
        'session' => '2026-27',
        'academic_session_id' => $session->id,
        'is_active' => true,
    ]);

    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.admission.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('currentAcademicSessionId', $session->id)
            ->where('admissionWindowOpen', true)
            ->where('admissionReady', true));
});

test('the admission page says when admissions open or closed and who can change the dates', function (string $now, bool $upcoming) {
    $admin = User::factory()->create();
    $tenant = createStudentCrudTenant($admin);
    $accountant = User::factory()->create();
    $tenant->users()->attach($accountant->id, ['role' => Tenant::ROLE_ACCOUNTANT]);
    $this->travelTo($now);
    $session = AcademicSession::create([
        'name' => '1448-1449 AH', 'code' => '1448', 'is_active' => true, 'is_current' => true,
        'admissions_open_at' => '2027-01-02', 'admissions_close_at' => '2027-03-01',
    ]);
    MadrasaClass::create(['name' => 'Qaida', 'type' => 'general', 'session' => $session->name, 'academic_session_id' => $session->id, 'is_active' => true]);

    $page = fn (User $user) => $this->actingAs($user)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.admission.create'))->assertOk();

    $page($admin)->assertInertia(fn ($inertia) => $inertia
        ->where('admissionReady', false)
        ->where('admissionWindowOpen', false)
        ->where('admissionWindow', [
            'session_name' => '1448-1449 AH',
            'opens_at' => '2027-01-02',
            'closes_at' => '2027-03-01',
            'upcoming' => $upcoming,
            'edit_url' => "/admin/academic-sessions/{$session->id}/edit",
        ]));
    $page($accountant)->assertInertia(fn ($inertia) => $inertia->where('admissionWindow.edit_url', null));
})->with([
    'before they open' => ['2026-12-25 12:00:00', true],
    'after they closed' => ['2027-03-02 12:00:00', false],
]);

test('admissions open and close with the day of the madrasa, not of the server', function (string $utc, bool $open) {
    $admin = User::factory()->create();
    $tenant = createStudentCrudTenant($admin);
    $this->travelTo($utc);
    $session = AcademicSession::create([
        'name' => '2027', 'code' => '2027', 'is_active' => true, 'is_current' => true,
        'admissions_open_at' => '2027-01-02', 'admissions_close_at' => '2027-03-01',
    ]);
    $class = MadrasaClass::create(['name' => 'Qaida', 'type' => 'general', 'session' => '2027', 'academic_session_id' => $session->id, 'is_active' => true]);

    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.admission.create'))->assertOk()
        ->assertInertia(fn ($page) => $page->where('admissionReady', $open)->where('admissionWindowOpen', $open));

    $answer = $this->post(route('admin.students.store'), [
        'name' => 'Boundary Student', 'father_name' => 'Guardian', 'class_id' => $class->id, 'academic_session_id' => $session->id,
        'gender' => 'male', 'status' => 'active', 'admission_mode' => '1', 'admission_date' => '2027-01-02',
        'date_of_birth' => '2015-03-15', 'address' => 'School Road',
    ]);
    $open ? $answer->assertSessionHasNoErrors() : $answer->assertSessionHasErrors('academic_session_id');
    expect(Student::where('name', 'Boundary Student')->exists())->toBe($open);
})->with([
    'the evening before, in Pakistan' => ['2027-01-01 18:59:00', false],
    'just after midnight in Pakistan' => ['2027-01-01 19:01:00', true],
    'the last evening in Pakistan' => ['2027-03-01 18:59:00', true],
    'the day after, in Pakistan' => ['2027-03-01 19:01:00', false],
]);

test('admission without a chosen section gets the first one with room', function () {
    $admin = User::factory()->create();
    $tenant = createStudentCrudTenant($admin);
    $session = AcademicSession::create(['name' => '2026-27', 'code' => '2026-27', 'is_active' => true, 'is_current' => true]);
    $class = MadrasaClass::create(['name' => 'Sectioned Class', 'type' => 'general', 'session' => '2026-27', 'is_active' => true]);
    $class->academicSessions()->attach($session->id, ['tenant_id' => $tenant->id]);
    StudentSection::create(['class_id' => $class->id, 'name' => 'A', 'is_active' => true]);

    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.students.store'), [
            'name' => 'Section Required Student', 'father_name' => 'Guardian', 'class_id' => $class->id,
            'gender' => 'male', 'status' => 'active', 'admission_mode' => '1',
            'admission_date' => '2026-12-07', 'date_of_birth' => '2015-03-15',
            'phone' => '03001234567', 'emergency_contact' => '03007654321', 'address' => 'School Road',
            'parent_declaration_accepted' => '1',
        ])->assertSessionHasNoErrors();

    expect(Student::query()->sole()->section?->name)->toBe('A');
});

test('admission rejects a class that has reached capacity', function () {
    $admin = User::factory()->create();
    $tenant = createStudentCrudTenant($admin);
    $session = AcademicSession::create([
        'name' => '2026-27',
        'code' => '2026-27',
        'is_active' => true,
        'is_current' => true,
    ]);
    $class = MadrasaClass::create([
        'name' => 'Full Class',
        'type' => 'general',
        'session' => '2026-27',
        'academic_session_id' => $session->id,
        'capacity' => 1,
        'is_active' => true,
    ]);
    $class->academicSessions()->attach($session->id, ['tenant_id' => $tenant->id]);
    Student::create([
        'name' => 'Existing Student',
        'gender' => 'male',
        'status' => 'active',
        'class_id' => $class->id,
        'academic_session_id' => $session->id,
    ]);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.students.store'), [
            'name' => 'At Capacity Student',
            'father_name' => 'Guardian',
            'class_id' => $class->id,
            'academic_session_id' => $session->id,
            'gender' => 'male',
            'status' => 'active',
            'admission_mode' => '1',
            'admission_date' => '2026-12-07',
            'date_of_birth' => '2015-03-15',
            'phone' => '03001234567',
            'email' => 'at-capacity@example.test',
            'create_student_account' => '1',
            'emergency_contact' => '03007654321',
            'address' => 'School Road',
            'parent_declaration_accepted' => '1',
        ])
        ->assertSessionHasErrors('class_id');

    expect(Student::where('name', 'At Capacity Student')->exists())->toBeFalse();
});

test('admission rejects a session outside its configured admission window', function () {
    $admin = User::factory()->create();
    $tenant = createStudentCrudTenant($admin);
    $this->travelTo('2026-01-15');
    $session = AcademicSession::create([
        'name' => '2026-27',
        'code' => '2026-27',
        'admissions_open_at' => '2026-01-01',
        'admissions_close_at' => '2026-01-14',
        'is_active' => true,
        'is_current' => true,
    ]);
    $class = MadrasaClass::create([
        'name' => 'Closed Admission Class',
        'type' => 'general',
        'session' => '2026-27',
        'academic_session_id' => $session->id,
        'is_active' => true,
    ]);
    $class->academicSessions()->attach($session->id, ['tenant_id' => $tenant->id]);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.students.store'), [
            'name' => 'Late Applicant',
            'father_name' => 'Guardian',
            'class_id' => $class->id,
            'academic_session_id' => $session->id,
            'gender' => 'male',
            'status' => 'active',
            'admission_mode' => '1',
            'admission_date' => '2026-01-15',
            'date_of_birth' => '2015-03-15',
            'phone' => '03001234567',
            'emergency_contact' => '03007654321',
            'address' => 'School Road',
            'parent_declaration_accepted' => '1',
        ])
        ->assertSessionHasErrors('academic_session_id');

    expect(Student::where('name', 'Late Applicant')->exists())->toBeFalse();
});

test('branch admin cannot assign a student to another branch class or section', function () {
    $branchAdmin = User::factory()->create();
    $tenant = Tenant::create(['name' => 'Branch Student Admission']);
    $tenant->users()->attach($branchAdmin->id, ['role' => Tenant::ROLE_BRANCH_ADMIN]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    $madrasa = Madrasa::factory()->create();
    $branchA = Branch::factory()->create(['madrasa_id' => $madrasa->id, 'tenant_id' => $tenant->id, 'name' => 'Branch A']);
    $branchB = Branch::factory()->create(['madrasa_id' => $madrasa->id, 'tenant_id' => $tenant->id, 'name' => 'Branch B']);
    giveBranch($branchAdmin, $branchA);
    $class = MadrasaClass::create([
        'name' => 'Branch B Class', 'type' => 'general', 'session' => '2026', 'branch_id' => $branchB->id, 'is_active' => true,
    ]);

    $this->actingAs($branchAdmin)->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.students.store'), [
            'name' => 'Wrong Branch Student', 'class_id' => $class->id, 'gender' => 'male', 'status' => 'active',
        ])->assertSessionHasErrors('class_id');

    // A class with no branch is for the owner and admins only.
    $unassigned = MadrasaClass::create([
        'name' => 'Unassigned Class', 'type' => 'general', 'session' => '2026', 'is_active' => true,
    ]);
    $this->actingAs($branchAdmin)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.admission.create'))
        ->assertInertia(fn ($page) => $page->has('classes', 0));
    $this->actingAs($branchAdmin)->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.students.store'), [
            'name' => 'Unassigned Class Student', 'class_id' => $unassigned->id, 'gender' => 'male', 'status' => 'active',
        ])->assertSessionHasErrors('class_id');

    $ownClass = MadrasaClass::create([
        'name' => 'Branch A Class', 'type' => 'general', 'session' => '2026', 'branch_id' => $branchA->id, 'is_active' => true,
    ]);
    $wrongSection = StudentSection::create([
        'tenant_id' => $tenant->id, 'branch_id' => $branchB->id, 'class_id' => $ownClass->id, 'name' => 'B', 'is_active' => true,
    ]);
    $this->actingAs($branchAdmin)->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.students.store'), [
            'name' => 'Wrong Branch Section Student', 'class_id' => $ownClass->id, 'section_id' => $wrongSection->id,
            'gender' => 'male', 'status' => 'active',
        ])->assertSessionHasErrors('section_id');

    // A section without its own branch belongs to the branch of its class.
    $plainSection = StudentSection::create([
        'tenant_id' => $tenant->id, 'branch_id' => null, 'class_id' => $ownClass->id, 'name' => 'A', 'is_active' => true,
    ]);
    $this->actingAs($branchAdmin)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.admission.create'))
        ->assertInertia(fn ($page) => $page
            ->has('classes', 1)
            ->where('classes.0.name', 'Branch A Class')
            ->has('sections', 1)
            ->where('sections.0.name', 'A'));
    $this->actingAs($branchAdmin)->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.students.store'), [
            'name' => 'Own Section Student', 'class_id' => $ownClass->id, 'section_id' => $plainSection->id,
            'gender' => 'male', 'status' => 'active',
        ])->assertSessionHasNoErrors();

    $student = Student::query()->where('name', 'Own Section Student')->firstOrFail();
    expect($student->branch_id)->toBe($branchA->id)
        ->and($student->section_id)->toBe($plainSection->id);
    expect(Student::query()->whereIn('name', ['Wrong Branch Student', 'Unassigned Class Student', 'Wrong Branch Section Student'])->exists())->toBeFalse();
});

test('roll number sequences increment independently by class and academic session', function () {
    $admin = User::factory()->create();
    $tenant = createStudentCrudTenant($admin);
    $session = AcademicSession::create(['name' => '2026-27', 'code' => '2026-27', 'is_active' => true, 'is_current' => true]);
    $class = MadrasaClass::create(['name' => 'Sequence Class', 'type' => 'general', 'session' => '2026-27', 'is_active' => true]);
    $otherClass = MadrasaClass::create(['name' => 'Other Sequence Class', 'type' => 'general', 'session' => '2026-27', 'is_active' => true]);

    $numbers = DB::transaction(fn () => [
        app(StudentRollNumberGenerator::class)->next($tenant, $class->id, $session->id),
        app(StudentRollNumberGenerator::class)->next($tenant, $class->id, $session->id),
        app(StudentRollNumberGenerator::class)->next($tenant, $otherClass->id, $session->id),
    ]);

    expect($numbers[0])->toEndWith('-001')
        ->and($numbers[1])->toEndWith('-002')
        ->and($numbers[2])->toEndWith('-001')
        ->and(strlen($numbers[0]))->toBeLessThanOrEqual(30);
});

test('completing a pending student admission assigns their login to the class session and subjects', function () {
    $admin = User::factory()->create();
    $tenant = createStudentCrudTenant($admin);
    $studentUser = User::factory()->create(['registration_role' => Tenant::ROLE_STUDENT]);
    $tenant->users()->attach($studentUser->id, ['role' => Tenant::ROLE_STUDENT]);
    $session = AcademicSession::create(['name' => '2026-27', 'code' => '2026-27', 'is_active' => true, 'is_current' => true]);
    $class = MadrasaClass::create(['name' => 'Assigned Class', 'type' => 'general', 'session' => '2026-27', 'is_active' => true]);
    $class->academicSessions()->attach($session->id, ['tenant_id' => $tenant->id]);
    $subject = Subject::create(['class_id' => $class->id, 'name' => 'Fiqh', 'total_marks' => 100, 'passing_marks' => 40]);
    DB::table('class_subject')->insert([
        'tenant_id' => $tenant->id, 'class_id' => $class->id, 'subject_id' => $subject->id,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $student = Student::create([
        'user_id' => $studentUser->id, 'name' => $studentUser->name, 'email' => $studentUser->email,
        'gender' => 'other', 'status' => 'pending_admission',
    ]);

    $this->actingAs($studentUser)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('student.dashboard'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('student/pending-admission')
            ->where('studentName', $student->name)
            ->missing('currentDarja'));

    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->patch(route('admin.students.update', $student), [
            'name' => $student->name, 'father_name' => 'Guardian', 'class_id' => $class->id,
            'academic_session_id' => $session->id, 'subject_ids' => [$subject->id],
            'gender' => 'other', 'status' => 'pending_admission', 'admission_mode' => '1',
            'admission_date' => '2026-12-07', 'date_of_birth' => '2015-03-15',
            'phone' => '03001234567', 'emergency_contact' => '03007654321', 'address' => 'School Road',
            'email' => $student->email,
            'parent_declaration_accepted' => '1',
        ])->assertSessionHasNoErrors();

    expect($student->refresh()->status)->toBe('active')
        ->and($student->class_id)->toBe($class->id)
        ->and($student->academic_session_id)->toBe($session->id)
        ->and($student->roll_number)->toMatch('/^[A-Z]-[0-9]{3,}$/')
        ->and($student->admission_number)->toBe('ADM-2027-001')
        ->and(StudentEnrollment::where('student_id', $student->id)->where('status', 'active')->exists())->toBeTrue();
    $this->assertDatabaseHas('student_subject', ['tenant_id' => $tenant->id, 'student_id' => $student->id, 'subject_id' => $subject->id]);

    $this->actingAs($studentUser)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('student.dashboard'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('student.class', 'Assigned Class')
            ->where('student.academicYear', '2026-27')
            ->where('currentDarja.name', 'Assigned Class')
            ->where('subjects.0.name', 'Fiqh'));

    $this->actingAs($studentUser)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('student.courses'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('currentDarja.name', 'Assigned Class')
            ->where('currentDarja.academicYear', '2026-27')
            ->where('subjects.0.name', 'Fiqh'));
});

test('completing a pending admission creates one student login after approval', function () {
    $admin = User::factory()->create();
    $tenant = createStudentCrudTenant($admin);
    $session = AcademicSession::create([
        'name' => '2026-27',
        'code' => '2026-27',
        'is_active' => true,
        'is_current' => true,
    ]);
    $class = MadrasaClass::create([
        'name' => 'Pending Admission Class',
        'type' => 'general',
        'session' => '2026-27',
        'is_active' => true,
    ]);
    $class->academicSessions()->attach($session->id, ['tenant_id' => $tenant->id]);
    $student = Student::create([
        'name' => 'Pending Admission Student',
        'gender' => 'female',
        'status' => 'pending_admission',
    ]);

    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->patch(route('admin.students.update', $student), [
            'name' => $student->name,
            'father_name' => 'Guardian',
            'class_id' => $class->id,
            'academic_session_id' => $session->id,
            'gender' => 'female',
            'status' => 'pending_admission',
            'admission_mode' => '1',
            'admission_date' => '2026-12-07',
            'date_of_birth' => '2015-03-15',
            'email' => 'pending-admission@example.test',
            'create_student_account' => '1',
            'address' => 'School Road',
        ])
        ->assertSessionHasNoErrors();

    $student->refresh();
    expect($student->status)->toBe('active')
        ->and($student->user_id)->not->toBeNull()
        ->and($student->user->email)->toBe('pending-admission@example.test');
    expect($tenant->users()->whereKey($student->user_id)->firstOrFail()->pivot->role)
        ->toBe(Tenant::ROLE_STUDENT);
    expect(User::query()->where('email', 'pending-admission@example.test')->count())
        ->toBe(1);
});

test('student dashboard preserves a null current darja when there is no active enrollment', function () {
    $admin = User::factory()->create();
    $tenant = createStudentCrudTenant($admin);
    $studentUser = User::factory()->create(['registration_role' => Tenant::ROLE_STUDENT]);
    $tenant->users()->attach($studentUser->id, ['role' => Tenant::ROLE_STUDENT]);
    $student = Student::create([
        'user_id' => $studentUser->id,
        'name' => $studentUser->name,
        'email' => $studentUser->email,
        'gender' => 'other',
        'status' => 'active',
    ]);

    $this->actingAs($studentUser)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('student.dashboard'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('student/dashboard')
            ->where('student.id', $student->id)
            ->where('currentDarja', null)
            ->has('subjects', 0));
});

test('admin status updates are recorded in student status history', function () {
    $admin = User::factory()->create();
    $tenant = createStudentCrudTenant($admin);
    $student = Student::create([
        'name' => 'Status Student',
        'gender' => 'female',
        'status' => 'active',
    ]);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->patch(route('admin.students.update', $student), [
            'name' => 'Status Student',
            'father_name' => '',
            'class_id' => '',
            'roll_number' => '',
            'phone' => '',
            'gender' => 'female',
            'admission_date' => '',
            'session' => '',
            'status' => 'suspended',
        ])
        ->assertSessionHasNoErrors();

    expect($student->refresh()->status)->toBe('suspended');
    expect(StudentStatusHistory::where('student_id', $student->id)
        ->where('previous_status', 'active')
        ->where('new_status', 'suspended')
        ->exists())->toBeTrue();
});

test('admin can archive and restore a student', function () {
    $admin = User::factory()->create();
    $tenant = createStudentCrudTenant($admin);
    $student = Student::create([
        'name' => 'Archived Student',
        'gender' => 'other',
        'status' => 'active',
    ]);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->delete(route('admin.students.destroy', $student))
        ->assertSessionHasNoErrors();

    expect(Student::withTrashed()->findOrFail($student->id)->deleted_at)->not->toBeNull();

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.students.restore', $student->id))
        ->assertSessionHasNoErrors();

    expect(Student::findOrFail($student->id)->deleted_at)->toBeNull();
});

test('admin cannot update a student belonging to another tenant', function () {
    $admin = User::factory()->create();
    $tenant = createStudentCrudTenant($admin);
    $foreignTenant = Tenant::create(['name' => 'Foreign Student Tenant']);
    app(TenantContext::class)->initialize(new Collection([$foreignTenant]), $foreignTenant);
    $foreignStudent = Student::create([
        'name' => 'Foreign Student',
        'gender' => 'male',
        'status' => 'active',
    ]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->patch(route('admin.students.update', $foreignStudent), [
            'name' => 'Changed Foreign Student',
            'gender' => 'male',
            'status' => 'active',
        ])
        ->assertNotFound();
});

test('student admission cannot assign a teacher from another tenant', function () {
    $admin = User::factory()->create();
    $tenant = createStudentCrudTenant($admin);
    $foreignTeacher = User::factory()->create();
    $foreignTenant = Tenant::create(['name' => 'Foreign Teacher Tenant']);
    $foreignTenant->users()->attach($foreignTeacher->id, ['role' => Tenant::ROLE_STAFF]);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.students.store'), [
            'name' => 'Assigned Teacher Validation Student',
            'gender' => 'male',
            'status' => 'active',
            'assigned_teacher_id' => $foreignTeacher->id,
        ])
        ->assertSessionHasErrors('assigned_teacher_id');
});

test('student admission rejects duplicate b-form and invalid section combinations', function () {
    $admin = User::factory()->create();
    $tenant = createStudentCrudTenant($admin);
    $session = AcademicSession::create([
        'name' => '2026-27',
        'code' => '2026-27',
        'is_active' => true,
        'is_current' => true,
    ]);
    $classA = MadrasaClass::create([
        'name' => 'Hifz',
        'type' => 'hifz',
        'session' => '2026-27',
        'academic_session_id' => $session->id,
        'is_active' => true,
    ]);
    $classB = MadrasaClass::create([
        'name' => 'Nazra',
        'type' => 'nazra',
        'session' => '2026-27',
        'academic_session_id' => $session->id,
        'is_active' => true,
    ]);
    $sectionA = StudentSection::create([
        'name' => 'A',
        'class_id' => $classA->id,
        'is_active' => true,
    ]);
    Student::create([
        'name' => 'Existing Student',
        'gender' => 'male',
        'status' => 'active',
        'b_form' => '12345-1234567-1',
    ]);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.students.store'), [
            'name' => 'Duplicate Student',
            'father_name' => 'Father',
            'gender' => 'male',
            'status' => 'active',
            'admission_mode' => '1',
            'b_form' => '12345-1234567-1',
            'class_id' => $classB->id,
            'academic_session_id' => $session->id,
            'section_id' => $sectionA->id,
            'phone' => '03001234567',
            'address' => 'Test address',
            'date_of_birth' => '2015-01-01',
            'emergency_contact' => '03007654321',
            'parent_declaration_accepted' => '1',
        ])
        ->assertSessionHasErrors(['b_form', 'section_id']);
});

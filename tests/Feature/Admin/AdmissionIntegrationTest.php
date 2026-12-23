<?php

use App\Models\AcademicSession;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentDocument;
use App\Models\StudentEnrollment;
use App\Models\StudentGuardian;
use App\Models\StudentSection;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('admission stores one student with placement guardian photo and document', function () {
    Storage::fake('private');
    Storage::fake('public');

    $admin = User::factory()->create();
    $tenant = Tenant::create(['name' => 'Admission integration test']);
    $tenant->users()->attach($admin->id, ['role' => Tenant::ROLE_OWNER]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    $session = AcademicSession::create([
        'name' => '2026-27', 'code' => '2026-27', 'is_active' => true, 'is_current' => true,
    ]);
    $class = MadrasaClass::create([
        'name' => 'Test class', 'type' => 'general', 'session' => '2026-27', 'is_active' => true,
    ]);
    $class->academicSessions()->attach($session->id, ['tenant_id' => $tenant->id]);
    $section = StudentSection::create(['class_id' => $class->id, 'name' => 'A', 'is_active' => true]);

    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.admission.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/students')
            ->where('admissionReady', true)
            ->where('currentAcademicSessionId', $session->id)
            ->where('classes.0.id', $class->id)
            ->where('sections.0.id', $section->id)
            ->where('sections.0.class_id', $class->id));

    $payload = [
        'name' => 'Integration Student', 'father_name' => 'Test Guardian',
        'guardian_name' => 'Test Guardian', 'guardian_relationship' => 'Father',
        'guardian_phone' => '03001234567', 'gender' => 'male', 'status' => 'active',
        'admission_mode' => '1', 'class_id' => $class->id, 'section_id' => $section->id,
        'academic_session_id' => $session->id, 'admission_date' => '2026-12-07',
        'date_of_birth' => '2015-03-15', 'phone' => '03007654321',
        'email' => 'integration-student@example.test',
        'emergency_contact' => '03001234567', 'address' => 'Test address',
        'b_form' => '12345-1234567-1', 'distinguishing_mark' => 'Small scar on left cheek',
        'parent_declaration_accepted' => '1',
        'create_student_account' => '1', 'photo' => UploadedFile::fake()->image('student.jpg'),
    ];
    $this->post(route('admin.students.store'), $payload)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.students.index'));

    $student = Student::query()->sole();
    expect($student->admission_number)->toStartWith("ADM-{$tenant->id}-2026-")
        ->and($student->roll_number)->toStartWith('R-2026-27-')
        ->and($student->class_id)->toBe($class->id)
        ->and($student->section_id)->toBe($section->id)
        ->and($student->academic_session_id)->toBe($session->id)
        ->and($student->distinguishing_mark)->toBe('Small scar on left cheek')
        ->and($student->user->email)->toBe('integration-student@example.test');
    expect($tenant->users()->whereKey($student->user_id)->firstOrFail()->pivot->role)
        ->toBe(Tenant::ROLE_STUDENT);
    Storage::disk('private')->assertExists($student->photo);
    expect(StudentGuardian::where('student_id', $student->id)->sole()->name)->toBe('Test Guardian');
    $enrollment = StudentEnrollment::where('student_id', $student->id)->sole();
    expect($enrollment->class_id)->toBe($class->id)
        ->and($enrollment->section_id)->toBe($section->id)
        ->and($enrollment->academic_session_id)->toBe($session->id);

    $this->post(route('admin.students.documents.store', $student), [
        'type' => 'b_form', 'title' => 'B-Form',
        'file' => UploadedFile::fake()->create('b-form.pdf', 100, 'application/pdf'),
    ])->assertSessionHasNoErrors();
    $document = StudentDocument::where('student_id', $student->id)->sole();
    Storage::disk('private')->assertExists($document->file_path);

    unset($payload['photo']);
    unset($payload['admission_date']);
    $payload['email'] = 'missing-date@example.test';
    $this->post(route('admin.students.store'), $payload)
        ->assertSessionHasErrors(['admission_date']);

    $payload['admission_date'] = '2026-12-07';
    $payload['email'] = 'duplicate-bform@example.test';
    $this->post(route('admin.students.store'), $payload)->assertSessionHasErrors(['b_form']);

    $payload['name'] = 'Integration Student Updated';
    $payload['guardian_name'] = 'Test Guardian Updated';
    $this->patch(route('admin.students.update', $student), $payload)
        ->assertSessionHasNoErrors()
        ->assertRedirect();
    expect($student->fresh()->name)->toBe('Integration Student Updated')
        ->and($student->guardians()->sole()->name)->toBe('Test Guardian Updated');
    expect(Student::count())->toBe(1)
        ->and(StudentGuardian::where('student_id', $student->id)->count())->toBe(1)
        ->and(StudentEnrollment::where('student_id', $student->id)->count())->toBe(1);
});

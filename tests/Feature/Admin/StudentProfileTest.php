<?php

use App\Models\Branch;
use App\Models\Madrasa;
use App\Models\Student;
use App\Models\StudentDocument;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('student profile displays only a tenant student and uploads a document', function () {
    Storage::fake('public');
    Storage::fake('private');

    $admin = User::factory()->create();
    $tenant = Tenant::create(['name' => 'Profile Madrasa']);
    $tenant->users()->attach($admin->id, ['role' => Tenant::ROLE_OWNER]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    $student = Student::create([
        'name' => 'Profile Student',
        'gender' => 'male',
        'status' => 'active',
        'admission_number' => 'DEA-PROFILE-001',
    ]);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.students.show', $student))
        ->assertOk();

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.students.documents.store', $student), [
            'type' => 'b_form',
            'title' => 'Student B-Form',
            'file' => UploadedFile::fake()->create('b-form.pdf', 100, 'application/pdf'),
        ])
        ->assertSessionHasNoErrors();

    $document = StudentDocument::firstOrFail();
    expect($document->tenant_id)->toBe($tenant->id)
        ->and($document->student_id)->toBe($student->id)
        ->and($document->original_filename)->toBe('b-form.pdf');
    Storage::disk('private')->assertExists($document->file_path);
    Storage::disk('public')->assertMissing($document->file_path);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.students.documents.download', [$student, $document]))
        ->assertOk();
});

test('student document uploads reject dangerous and oversized files', function () {
    Storage::fake('private');
    Storage::fake('public');
    $admin = User::factory()->create();
    $tenant = Tenant::create(['name' => 'Document Validation Tenant']);
    $tenant->users()->attach($admin->id, ['role' => Tenant::ROLE_OWNER]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
    $student = Student::create(['name' => 'Validated Student', 'gender' => 'male', 'status' => 'active']);

    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.students.documents.store', $student), [
            'type' => 'other', 'title' => 'Executable',
            'file' => UploadedFile::fake()->create('payload.php', 10, 'application/x-php'),
        ])->assertSessionHasErrors('file');

    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.students.documents.store', $student), [
            'type' => 'other', 'title' => 'Too large',
            'file' => UploadedFile::fake()->create('large.pdf', 5121, 'application/pdf'),
        ])->assertSessionHasErrors('file');
});

test('a branch admin cannot download another branches student document', function () {
    Storage::fake('private');
    Storage::fake('public');
    $admin = User::factory()->create();
    $tenant = Tenant::create(['name' => 'Branch Document Tenant']);
    $tenant->users()->attach($admin->id, ['role' => Tenant::ROLE_BRANCH_ADMIN]);
    $madrasa = Madrasa::factory()->create();
    $branchA = Branch::factory()->create(['madrasa_id' => $madrasa->id, 'tenant_id' => $tenant->id, 'name' => 'Documents A', 'is_active' => true]);
    $branchB = Branch::factory()->create(['madrasa_id' => $madrasa->id, 'tenant_id' => $tenant->id, 'name' => 'Documents B', 'is_active' => true]);
    $admin->forceFill(['branch_id' => $branchA->id])->save();
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
    $student = Student::create(['name' => 'Other Branch Document Student', 'gender' => 'female', 'status' => 'active', 'branch_id' => $branchB->id]);
    $path = "tenants/{$tenant->id}/students/{$student->id}/documents/secret.pdf";
    Storage::disk('private')->put($path, 'private');
    $document = StudentDocument::create([
        'student_id' => $student->id,
        'type' => 'other',
        'title' => 'Secret record',
        'file_path' => $path,
        'mime_type' => 'application/pdf',
    ]);

    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.students.documents.download', [$student, $document]))
        ->assertForbidden();

    $this->post(route('admin.students.documents.store', $student), [
        'type' => 'other', 'title' => 'Attempted replacement',
        'file' => UploadedFile::fake()->create('replacement.pdf', 20, 'application/pdf'),
    ])->assertForbidden();
    $this->delete(route('admin.students.documents.destroy', [$student, $document]))
        ->assertForbidden();
    $this->assertDatabaseHas('student_documents', ['id' => $document->id, 'file_path' => $path]);
    Storage::disk('private')->assertExists($path);
});

test('missing private student documents return a safe 404 response', function () {
    Storage::fake('private');
    Storage::fake('public');
    $admin = User::factory()->create();
    $tenant = Tenant::create(['name' => 'Missing File Tenant']);
    $tenant->users()->attach($admin->id, ['role' => Tenant::ROLE_OWNER]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
    $student = Student::create(['name' => 'Missing File Student', 'gender' => 'male', 'status' => 'active']);
    $document = StudentDocument::create([
        'student_id' => $student->id,
        'type' => 'other',
        'title' => 'Missing file',
        'file_path' => "tenants/{$tenant->id}/students/{$student->id}/documents/missing.pdf",
        'mime_type' => 'application/pdf',
    ]);

    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.students.documents.download', [$student, $document]))
        ->assertNotFound();
});

test('cross tenant student profile returns not found', function () {
    Storage::fake('private');
    $admin = User::factory()->create();
    $tenant = Tenant::create(['name' => 'Selected Profile Madrasa']);
    $tenant->users()->attach($admin->id, ['role' => Tenant::ROLE_OWNER]);

    $foreignTenant = Tenant::create(['name' => 'Foreign Profile Madrasa']);
    app(TenantContext::class)->initialize(new Collection([$foreignTenant]), $foreignTenant);
    $foreignStudent = Student::create([
        'name' => 'Foreign Profile Student',
        'gender' => 'female',
        'status' => 'active',
    ]);
    $foreignDocument = StudentDocument::create([
        'student_id' => $foreignStudent->id,
        'type' => 'other',
        'title' => 'Foreign document',
        'file_path' => "tenants/{$foreignTenant->id}/students/{$foreignStudent->id}/documents/foreign.pdf",
        'mime_type' => 'application/pdf',
    ]);

    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.students.show', $foreignStudent))
        ->assertNotFound();

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.students.documents.download', [$foreignStudent->id, $foreignDocument->id]))
        ->assertNotFound();
});

test('student document path tampering cannot read files outside its tenant student directory', function () {
    Storage::fake('private');
    Storage::fake('public');
    $admin = User::factory()->create();
    $tenant = Tenant::create(['name' => 'Document Path Validation Tenant']);
    $tenant->users()->attach($admin->id, ['role' => Tenant::ROLE_OWNER]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
    $student = Student::create(['name' => 'Path Validation Student', 'gender' => 'female', 'status' => 'active']);
    $document = StudentDocument::create([
        'student_id' => $student->id, 'type' => 'other', 'title' => 'Tampered path',
        'file_path' => "tenants/{$tenant->id}/students/{$student->id}/documents/../../../../.env",
        'mime_type' => 'text/plain',
    ]);
    Storage::disk('private')->put('.env', 'PRIVATE_CONFIG_SECRET');

    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.students.documents.download', [$student, $document]))
        ->assertNotFound();
});

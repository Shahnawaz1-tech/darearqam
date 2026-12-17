<?php

use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;

function documentsTenant(User $user, string $name = 'Documents Madrasa'): Tenant
{
    $tenant = Tenant::create(['name' => $name]);
    $tenant->users()->attach($user->id, ['role' => Tenant::ROLE_OWNER]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    return $tenant;
}

test('admin can generate and print a student certificate', function () {
    $admin = User::factory()->create();
    $tenant = documentsTenant($admin);
    $class = MadrasaClass::create([
        'name' => 'Certificate Class',
        'type' => 'general',
        'session' => '2026',
        'is_active' => true,
    ]);
    $student = Student::create([
        'name' => 'Certificate Student',
        'father_name' => 'Certificate Father',
        'admission_number' => 'DEA-CERT-001',
        'gender' => 'male',
        'status' => 'active',
        'class_id' => $class->id,
    ]);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.documents.certificates.store'), [
            'student_id' => $student->id,
            'type' => 'character',
            'title' => 'Character Certificate',
            'content' => 'The student maintained excellent conduct.',
            'issue_date' => '2026-12-10',
            'principal_name' => 'Principal Test',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $certificate = $student->tenant_id
        ? \App\Models\StudentCertificate::where('student_id', $student->id)->firstOrFail()
        : null;

    expect($certificate)->not->toBeNull()
        ->and($certificate->certificate_number)->toStartWith('CERT-')
        ->and($certificate->verification_token)->toHaveLength(64);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.documents.index', ['section' => 'certificates', 'search' => 'Certificate', 'certificate_type' => 'character']))
        ->assertOk()
        ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->component('admin/documents/index')
            ->where('certificates.total', 1)
            ->where('certificates.data.0.certificate_number', $certificate->certificate_number));

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.documents.certificates.print', $certificate))
        ->assertOk()
        ->assertSee($certificate->certificate_number)
        ->assertSee('Print / Save PDF');

    app(TenantContext::class)->initialize(new Collection, null);
    $this->app['auth']->guard()->logout();

    expect(parse_url(route('documents.verify-certificate', ['token' => $certificate->verification_token]), PHP_URL_PATH))
        ->toBe('/documents/verify-certificate/'.$certificate->verification_token);

    $this->get(route('documents.verify-certificate', ['token' => $certificate->verification_token]))
        ->assertOk()
        ->assertSee('Certificate verified')
        ->assertSee('Certificate Student');

    $this->get(route('documents.verify-certificate.legacy', ['token' => $certificate->verification_token]))
        ->assertOk()
        ->assertSee($certificate->certificate_number);

    expect(\Illuminate\Support\Facades\DB::table('certificate_verification_logs')
        ->where('certificate_id', $certificate->id)
        ->count())->toBe(2);

    $this->get('/documents/verify-certificate/'.str_repeat('z', 64))
        ->assertNotFound()
        ->assertSee('Certificate could not be verified')
        ->assertDontSee('Certificate Student');
});

test('documents index and certificate route isolate another tenant', function () {
    $admin = User::factory()->create();
    $tenant = documentsTenant($admin, 'Own Documents Madrasa');
    $otherTenant = Tenant::create(['name' => 'Foreign Documents Madrasa']);
    app(TenantContext::class)->initialize(new Collection([$otherTenant]), $otherTenant);
    $foreignStudent = Student::create([
        'name' => 'Foreign Certificate Student',
        'gender' => 'female',
        'status' => 'active',
    ]);
    $foreignCertificate = \App\Models\StudentCertificate::create([
        'student_id' => $foreignStudent->id,
        'certificate_number' => 'CERT-FOREIGN-001',
        'type' => 'bonafide',
        'title' => 'Bonafide Certificate',
        'content' => 'Foreign certificate',
        'verification_token' => str_repeat('a', 64),
        'issue_date' => '2026-12-10',
    ]);

    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.documents.certificates.print', $foreignCertificate))
        ->assertNotFound();

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.documents.certificates.store'), [
            'student_id' => $foreignStudent->id,
            'type' => 'bonafide',
            'title' => 'Bonafide Certificate',
            'content' => 'Attempted foreign issue',
            'issue_date' => '2026-12-10',
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('student_id');
});

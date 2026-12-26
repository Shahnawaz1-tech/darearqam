<?php

use App\Models\AcademicSession;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

function studentIdCardTenant(User $user, string $name): Tenant
{
    $tenant = Tenant::create(['name' => $name]);
    $tenant->users()->attach($user->id, ['role' => Tenant::ROLE_STUDENT]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    return $tenant;
}

test('the student sees the ID card of the office, with the photo of the office while there is no other', function () {
    $user = User::factory()->create();
    $tenant = studentIdCardTenant($user, 'Dar-e-Arqam Gurguri');
    Storage::fake('private');
    $session = AcademicSession::create(['name' => '1448-49', 'code' => '1448-49', 'is_active' => true, 'is_current' => true]);
    $class = MadrasaClass::create(['name' => 'Hifz Quran', 'type' => 'hifz', 'session' => '1448-49', 'is_active' => true]);
    $class->academicSessions()->attach($session->id, ['tenant_id' => $tenant->id]);
    $photoPath = UploadedFile::fake()->image('shah-nawaz.png', 120, 160)
        ->store("tenants/{$tenant->id}/students/photos", 'private');
    $student = Student::create([
        'user_id' => $user->id,
        'class_id' => $class->id,
        'academic_session_id' => $session->id,
        'name' => 'Shah Nawaz',
        'roll_number' => 'HIFZ-0042',
        'admission_number' => 'DEA-1-1448-0001',
        'photo' => $photoPath,
        'academic_year' => $session->name,
        'gender' => 'male',
        'status' => 'active',
    ]);
    StudentEnrollment::create([
        'student_id' => $student->id,
        'class_id' => $class->id,
        'academic_session_id' => $session->id,
        'academic_year' => $session->name,
        'started_at' => now()->toDateString(),
        'status' => 'active',
    ]);

    $this->actingAs($user)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('student.id-card'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('student/profile')
            ->where('view', 'card')
            ->where('card.name', 'Shah Nawaz')
            ->where('card.roll_number', 'HIFZ-0042')
            ->where('card.class_name', 'Hifz Quran')
            ->where('card.session_name', '1448-49')
            ->where('card.photo', $student->photoUrl())
            ->where('school.name', 'Dar-e-Arqam Gurguri'));

    expect($student->photoUrl())->toStartWith(route('student-files.students.photo', $student));
    $this->get($student->photoUrl())->assertOk();
});

test('student ID card cannot read a student record from another tenant', function () {
    $user = User::factory()->create();
    $tenant = studentIdCardTenant($user, 'Student Home Madrasa');
    $otherTenant = Tenant::create(['name' => 'Other Madrasa']);
    app(TenantContext::class)->initialize(new Collection([$otherTenant]), $otherTenant);
    Student::create([
        'user_id' => $user->id,
        'name' => 'Foreign Student Record',
        'gender' => 'male',
        'status' => 'active',
    ]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    $this->actingAs($user)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('student.id-card'))
        ->assertForbidden()
        ->assertDontSee('Foreign Student Record');
});

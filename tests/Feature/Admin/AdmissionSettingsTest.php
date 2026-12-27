<?php

use App\Models\AdmissionBloodGroup;
use App\Models\AdmissionDepartment;
use App\Models\AdmissionProvince;
use App\Models\MadrasaClass;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Database\Seeders\AdmissionCatalogSeeder;
use Illuminate\Database\Eloquent\Collection;

function admissionSettingsTenant(User $user, string $role = Tenant::ROLE_OWNER): Tenant
{
    $tenant = Tenant::create(['name' => 'Admission Settings Madrasa']);
    $tenant->users()->attach($user->id, ['role' => $role]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    return $tenant;
}

test('admin can create and update a tenant admission department', function () {
    $admin = User::factory()->create();
    $tenant = admissionSettingsTenant($admin);
    $otherTenant = Tenant::create(['name' => 'Untrusted Tenant Assignment']);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.admission-settings.store', ['catalog' => 'departments']), [
            'name' => 'Hifz-ul-Quran',
            'name_ur' => 'حفظ القرآن',
            'code' => 'HIFZ',
            'description' => 'Quran memorisation programme',
            'is_active' => true,
            'sort_order' => 1,
            'tenant_id' => $otherTenant->id,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $department = AdmissionDepartment::query()->where('code', 'HIFZ')->firstOrFail();
    expect($department->name_ur)->toBe('حفظ القرآن')
        ->and($department->tenant_id)->toBe($tenant->id);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->patch(route('admin.admission-settings.update', [
            'catalog' => 'departments',
            'record' => $department->id,
        ]), [
            'name' => 'Hifz Programme',
            'name_ur' => 'حفظ القرآن',
            'code' => 'HIFZ',
            'description' => null,
            'is_active' => false,
            'sort_order' => 2,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($department->refresh()->name)->toBe('Hifz Programme')
        ->and($department->is_active)->toBeFalse();
});

test('admin cannot delete a department assigned to a class', function () {
    $admin = User::factory()->create();
    $tenant = admissionSettingsTenant($admin);
    $department = AdmissionDepartment::create(['name' => 'Nazra', 'code' => 'NAZRA']);
    MadrasaClass::create([
        'name' => 'Nazra Darja',
        'type' => 'nazra',
        'department_id' => $department->id,
        'session' => '2026',
        'is_active' => true,
    ]);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->delete(route('admin.admission-settings.destroy', [
            'catalog' => 'departments',
            'record' => $department->id,
        ]))
        ->assertStatus(422);

    $this->assertModelExists($department);
});

test('setting updates cannot access another tenant department', function () {
    $admin = User::factory()->create();
    $tenant = admissionSettingsTenant($admin);
    $localDepartment = AdmissionDepartment::create(['name' => 'Local', 'code' => 'LOCAL']);

    $otherTenant = Tenant::create(['name' => 'Foreign Admission Settings Madrasa']);
    app(TenantContext::class)->initialize(new Collection([$otherTenant]), $otherTenant);
    $foreignDepartment = AdmissionDepartment::create(['name' => 'Foreign', 'code' => 'FOREIGN']);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->patch(route('admin.admission-settings.update', [
            'catalog' => 'departments',
            'record' => $foreignDepartment->id,
        ]), [
            'name' => 'Changed by foreign tenant',
            'name_ur' => null,
            'code' => 'FOREIGN',
            'description' => null,
            'is_active' => true,
            'sort_order' => 0,
        ])
        ->assertNotFound();

    expect($localDepartment->refresh()->name)->toBe('Local');
    $this->assertDatabaseHas('admission_departments', [
        'id' => $foreignDepartment->id,
        'name' => 'Foreign',
    ]);
});

test('default catalogs seed per tenant and link existing classes to departments', function () {
    $admin = User::factory()->create();
    admissionSettingsTenant($admin);
    $class = MadrasaClass::create([
        'name' => 'Existing Hifz Class',
        'type' => 'hifz',
        'session' => '2026',
        'is_active' => true,
    ]);

    app(AdmissionCatalogSeeder::class)->run();

    expect(AdmissionDepartment::query()->count())->toBe(6)
        ->and(AdmissionBloodGroup::query()->count())->toBe(8)
        ->and($class->refresh()->department?->code)->toBe('HIFZ');
});

test('admin can save bilingual blood groups with the catalog-specific code limit', function () {
    $admin = User::factory()->create();
    $tenant = admissionSettingsTenant($admin);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.admission-settings.store', ['catalog' => 'blood-groups']), [
            'name' => 'AB+',
            'name_ur' => 'اے بی پازیٹو',
            'code' => 'AB_POS',
            'is_active' => true,
            'sort_order' => 0,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(AdmissionBloodGroup::query()->where('code', 'AB_POS')->value('name_ur'))
        ->toBe('اے بی پازیٹو');
});

test('admission setting parent records must belong to the current tenant', function () {
    $admin = User::factory()->create();
    $tenant = admissionSettingsTenant($admin);
    $otherTenant = Tenant::create(['name' => 'Another Admission Settings Madrasa']);
    app(TenantContext::class)->initialize(new Collection([$otherTenant]), $otherTenant);
    $otherProvince = AdmissionProvince::create(['name' => 'Other Province', 'code' => 'OTHER']);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.admission-settings.store', ['catalog' => 'districts']), [
            'name' => 'Foreign District',
            'name_ur' => null,
            'code' => 'FOREIGN',
            'province_id' => $otherProvince->id,
            'is_active' => true,
            'sort_order' => 0,
        ])
        ->assertSessionHasErrors([
            'province_id' => 'The selected province id is invalid.',
        ]);
});

test('a new entry needs no code and no place: the code comes from the name and it goes last', function () {
    $admin = User::factory()->create();
    // Another madrasa already uses the same code. That is none of this one's business.
    $other = Tenant::create(['name' => 'Another Admission Settings Madrasa']);
    app(TenantContext::class)->initialize(new Collection([$other]), $other);
    AdmissionDepartment::create(['name' => 'Night Hifz', 'code' => 'NIGHT_HIFZ', 'sort_order' => 90]);
    $tenant = admissionSettingsTenant($admin);
    $add = fn (string $catalog, array $data) => $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.admission-settings.store', ['catalog' => $catalog]), ['code' => null, 'sort_order' => null, 'is_active' => true, ...$data])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $add('departments', ['name' => 'Night Hifz']);
    $add('departments', ['name' => 'Night  hifz!']);
    $add('departments', ['name' => 'حفظ']);
    $add('departments', ['name' => str_repeat('Long name ', 10)]);
    $add('blood-groups', ['name' => 'A+']);
    $add('blood-groups', ['name' => 'A-']);

    $departments = AdmissionDepartment::query()->orderBy('id')->get();
    expect($departments->pluck('sort_order')->all())->toBe([0, 1, 2, 3])
        ->and($departments->take(2)->pluck('code')->all())->toBe(['NIGHT_HIFZ', 'NIGHT_HIFZ_2'])
        ->and($departments->pluck('code')->filter()->unique())->toHaveCount(4)
        ->and(strlen($departments->last()->code))->toBeLessThanOrEqual(40)
        ->and(AdmissionBloodGroup::query()->orderBy('id')->pluck('code')->all())->toBe(['A', 'A_2']);
});

test('leaving the code and the place empty while changing an entry keeps them', function () {
    $admin = User::factory()->create();
    $tenant = admissionSettingsTenant($admin);
    $department = AdmissionDepartment::create(['name' => 'Hifz', 'code' => 'HIFZ', 'sort_order' => 7]);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->patch(route('admin.admission-settings.update', ['catalog' => 'departments', 'record' => $department->id]), [
            'name' => 'Hifz Programme', 'code' => '', 'sort_order' => '', 'is_active' => true,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($department->refresh()->only(['name', 'code', 'sort_order']))
        ->toBe(['name' => 'Hifz Programme', 'code' => 'HIFZ', 'sort_order' => 7]);
});

test('the lists carry the name in the language of the reader', function () {
    $admin = User::factory()->create();
    $admin->forceFill(['locale' => 'ur'])->save();
    $tenant = admissionSettingsTenant($admin);
    AdmissionDepartment::create(['name' => 'Night class', 'name_ur' => 'رات کی کلاس', 'code' => 'NIGHT']);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.admission-settings.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('catalogs.departments.0.name', 'Night class')
            ->where('catalogs.departments.0.label', 'رات کی کلاس'));
});

test('non-admin tenant members cannot access admission settings', function () {
    $staff = User::factory()->create();
    $tenant = admissionSettingsTenant($staff, Tenant::ROLE_STAFF);

    $this->actingAs($staff)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.admission-settings.index'))
        ->assertForbidden();
});

test('guests are redirected to login before loading admission settings', function () {
    $this->get(route('admin.admission-settings.index'))
        ->assertRedirect(route('login'));
});

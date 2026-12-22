<?php

use App\Models\Branch;
use App\Models\Madrasa;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Inertia\Testing\AssertableInertia as Assert;

/** A madrasa with an owner, one active and one archived student. */
function archiveFixture(string $name): array
{
    $owner = User::factory()->create();
    $tenant = Tenant::create(['name' => $name]);
    $tenant->users()->attach($owner->id, ['role' => Tenant::ROLE_OWNER]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
    $active = Student::create(['name' => "$name Active", 'status' => 'active']);
    $archived = Student::create(['name' => "$name Archived", 'status' => 'active']);
    $archived->delete();

    return compact('tenant', 'owner', 'active', 'archived');
}

test('the owner sees archived students only when asking for them, and can restore one', function () {
    $other = archiveFixture('Other');
    $mine = archiveFixture('Mine');
    $this->actingAs($mine['owner'])->withSession(['current_tenant_id' => $mine['tenant']->id]);

    $this->get(route('admin.students.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('students.data', 1)
        ->where('students.data.0.name', 'Mine Active'));

    $this->get(route('admin.students.index', ['trashed' => '1']))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('students.data', 1)
        ->where('students.data.0.name', 'Mine Archived')
        ->where('canArchive', true));

    $this->post(route('admin.students.restore', $other['archived']->id))->assertNotFound();
    $this->post(route('admin.students.restore', $mine['archived']->id))->assertRedirect();

    expect(Student::query()->whereKey($mine['archived']->id)->exists())->toBeTrue()
        ->and(Student::withTrashed()->withoutGlobalScopes()->find($other['archived']->id)->trashed())->toBeTrue();
});

test('a branch admin can neither list nor restore archived students', function () {
    $mine = archiveFixture('Branch');
    $madrasa = Madrasa::create(['name' => 'Parent', 'slug' => 'parent']);
    $branch = Branch::factory()->create(['madrasa_id' => $madrasa->id, 'tenant_id' => $mine['tenant']->id]);
    $admin = User::factory()->create(['branch_id' => $branch->id]);
    $mine['tenant']->users()->attach($admin->id, ['role' => Tenant::ROLE_BRANCH_ADMIN]);
    $mine['archived']->forceFill(['branch_id' => $branch->id])->save();
    $this->actingAs($admin)->withSession(['current_tenant_id' => $mine['tenant']->id]);

    $this->get(route('admin.students.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('canArchive', false));
    $this->get(route('admin.students.index', ['trashed' => '1']))->assertForbidden();
    $this->post(route('admin.students.restore', $mine['archived']->id))->assertForbidden();
});

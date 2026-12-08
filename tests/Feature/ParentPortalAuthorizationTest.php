<?php

use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;

test('parents cannot view another family student in the parent portal', function () {
    $tenant = Tenant::create(['name' => 'Parent Portal Tenant']);
    $parent = User::factory()->create(['is_parent_account' => true]);
    $tenant->users()->attach($parent->id, ['role' => Tenant::ROLE_PARENT]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    $ownChild = Student::create(['name' => 'Own Child', 'gender' => 'male', 'status' => 'active']);
    StudentGuardian::create([
        'student_id' => $ownChild->id,
        'user_id' => $parent->id,
        'name' => $parent->name,
        'relationship' => 'Father',
        'is_primary' => true,
    ]);
    $otherChild = Student::create(['name' => 'Other Child', 'gender' => 'female', 'status' => 'active']);

    $this->actingAs($parent)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('parent.children.show', $otherChild))
        ->assertNotFound();
});

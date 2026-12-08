<?php

use App\Models\Branch;
use App\Models\Madrasa;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Inertia\Testing\AssertableInertia as Assert;

test('branch admin dashboard counts and student lists include only the assigned branch', function () {
    $tenant = Tenant::create(['name' => 'Branch Dashboard Tenant']);
    $branchAdmin = User::factory()->create();
    $tenant->users()->attach($branchAdmin->id, ['role' => Tenant::ROLE_BRANCH_ADMIN]);
    $madrasa = Madrasa::factory()->create();
    $branchA = Branch::factory()->create(['madrasa_id' => $madrasa->id, 'tenant_id' => $tenant->id, 'name' => 'Dashboard A', 'is_active' => true]);
    $branchB = Branch::factory()->create(['madrasa_id' => $madrasa->id, 'tenant_id' => $tenant->id, 'name' => 'Dashboard B', 'is_active' => true]);
    $branchAdmin->forceFill(['branch_id' => $branchA->id])->save();
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    Student::create(['name' => 'Visible Dashboard Student', 'gender' => 'male', 'status' => 'active', 'branch_id' => $branchA->id]);
    Student::create(['name' => 'Hidden Dashboard Student', 'gender' => 'female', 'status' => 'active', 'branch_id' => $branchB->id]);

    $this->actingAs($branchAdmin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats.totalStudents', 1)
            ->where('stats.activeStudents', 1)
            ->where('stats.totalBranches', 1)
            ->has('students', 1)
            ->where('students.0.name', 'Visible Dashboard Student')
            ->where('activities.0.description', 'Visible Dashboard Student enrolled (unassigned)'));
});

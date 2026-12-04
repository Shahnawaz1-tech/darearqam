<?php

use App\Models\Tenant;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('approved student without an admission record sees the pending admission page instead of a forbidden response', function () {
    $tenant = Tenant::create(['name' => 'Dar-e-Arqam']);
    $student = User::factory()->create([
        'registration_status' => 'approved',
        'registration_role' => Tenant::ROLE_STUDENT,
        'registration_tenant_id' => $tenant->id,
    ]);
    $tenant->users()->attach($student->id, ['role' => Tenant::ROLE_STUDENT]);

    $this->actingAs($student)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('student.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('student/pending-admission'));

    $this->assertDatabaseHas('students', [
        'tenant_id' => $tenant->id,
        'user_id' => $student->id,
        'status' => 'pending_admission',
    ]);
});

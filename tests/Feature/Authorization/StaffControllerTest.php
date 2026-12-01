<?php

use App\Models\Tenant;
use App\Models\User;

beforeEach(function () {
    $this->tenant = Tenant::create(['name' => 'Test Madrasa']);
    
    $this->admin = User::factory()->create();
    $this->tenant->users()->attach($this->admin->id, ['role' => Tenant::ROLE_OWNER]);
    
    $this->branchAdmin = User::factory()->create();
    $this->tenant->users()->attach($this->branchAdmin->id, ['role' => Tenant::ROLE_ADMIN]);
    
    $this->staff = User::factory()->create();
    $this->tenant->users()->attach($this->staff->id, ['role' => Tenant::ROLE_STAFF]);
});

test('StaffController: index returns 403 for accountants/staff', function () {
    $this->actingAs($this->staff)
        ->withSession(['current_tenant_id' => $this->tenant->id])
        ->get(route('admin.staff.index'))
        ->assertForbidden();
});

test('StaffController: index allows madrasa admin', function () {
    $this->actingAs($this->admin)
        ->withSession(['current_tenant_id' => $this->tenant->id])
        ->get(route('admin.staff.index'))
        ->assertOk();
});

test('StaffController: store returns 403 for branch admins', function () {
    $this->actingAs($this->branchAdmin)
        ->withSession(['current_tenant_id' => $this->tenant->id])
        ->post(route('admin.staff.store'), [
            'name' => 'New Staff',
            'email' => 'newstaff@example.com',
            'password' => 'password123',
            'class_ids' => [],
        ])
        ->assertForbidden();
});

test('StaffController: update returns 403 for branch admins', function () {
    $this->actingAs($this->branchAdmin)
        ->withSession(['current_tenant_id' => $this->tenant->id])
        ->patch(route('admin.staff.update', $this->staff), [
            'name' => 'Updated Staff',
            'email' => $this->staff->email,
            'role' => 'staff',
            'class_ids' => [],
        ])
        ->assertForbidden();
});

test('StaffController: destroy returns 403 for branch admins', function () {
    $this->actingAs($this->branchAdmin)
        ->withSession(['current_tenant_id' => $this->tenant->id])
        ->delete(route('admin.staff.destroy', $this->staff))
        ->assertForbidden();
});

test('StaffController: authorized admin access works (preservation)', function () {
    $this->actingAs($this->admin)
        ->withSession(['current_tenant_id' => $this->tenant->id])
        ->patch(route('admin.staff.update', $this->staff), [
            'name' => 'Updated Staff',
            'email' => $this->staff->email,
            'role' => 'staff',
            'class_ids' => [],
        ])
        ->assertRedirect();
});
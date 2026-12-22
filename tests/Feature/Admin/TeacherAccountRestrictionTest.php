<?php

use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantInvitations;
use Inertia\Testing\AssertableInertia as Assert;

/** @return array{Tenant, User, User} */
function teacherRestrictionContext(string $teacherRole = Tenant::ROLE_STAFF): array
{
    $tenant = Tenant::create(['name' => 'Restricted School']);
    $owner = User::factory()->create();
    $teacher = User::factory()->create();
    $tenant->users()->attach($owner->id, ['role' => Tenant::ROLE_OWNER]);
    $tenant->users()->attach($teacher->id, ['role' => $teacherRole]);

    return [$tenant, $owner, $teacher];
}

function accountIn(Tenant $tenant, string $role, string $status): User
{
    $account = User::factory()->create([
        'name' => 'Original Name',
        'registration_status' => $status,
        'registration_role' => $role,
        'registration_tenant_id' => $tenant->id,
        'is_active' => $status !== 'suspended',
    ]);
    if ($status !== 'pending') {
        $tenant->users()->attach($account->id, ['role' => $role]);
    }

    return $account;
}

test('a teacher cannot edit, remove or suspend a student or parent account', function (string $teacherRole, string $targetRole) {
    [$tenant, , $teacher] = teacherRestrictionContext($teacherRole);
    $account = accountIn($tenant, $targetRole, 'approved');
    $this->actingAs($teacher)->withSession(['current_tenant_id' => $tenant->id]);

    $this->patch(route('admin.users.update', $account), ['name' => 'Changed', 'email' => $account->email])
        ->assertForbidden();
    $this->delete(route('admin.users.destroy', $account))->assertForbidden();
    $this->patch(route('admin.user-approvals.update', $account), ['action' => 'suspend', 'reason' => 'No longer attends'])
        ->assertForbidden();

    $account->refresh();
    expect($account->name)->toBe('Original Name')
        ->and((bool) $account->is_active)->toBeTrue()
        ->and($account->registration_status)->toBe('approved');
    $this->assertDatabaseHas('tenant_user', ['tenant_id' => $tenant->id, 'user_id' => $account->id, 'role' => $targetRole]);
})->with([Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER])->with([Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT]);

test('a teacher cannot reactivate a suspended account', function () {
    [$tenant, , $teacher] = teacherRestrictionContext();
    $account = accountIn($tenant, Tenant::ROLE_STUDENT, 'suspended');

    $this->actingAs($teacher)->withSession(['current_tenant_id' => $tenant->id])
        ->patch(route('admin.user-approvals.update', $account), ['action' => 'reactivate'])
        ->assertForbidden();

    expect($account->fresh()->registration_status)->toBe('suspended');
});

test('a teacher cannot cancel an invitation', function () {
    [$tenant, $owner, $teacher] = teacherRestrictionContext();
    $invitation = app(TenantInvitations::class)->invite($tenant, User::factory()->create(), Tenant::ROLE_PARENT, $owner);

    $this->actingAs($teacher)->withSession(['current_tenant_id' => $tenant->id])
        ->delete(route('admin.invitations.destroy', $invitation))
        ->assertForbidden();

    $this->assertDatabaseHas('tenant_invitations', ['id' => $invitation->id]);
});

test('a teacher can still approve a new sign-up', function () {
    [$tenant, , $teacher] = teacherRestrictionContext();
    $pending = accountIn($tenant, Tenant::ROLE_PARENT, 'pending');

    $this->actingAs($teacher)->withSession(['current_tenant_id' => $tenant->id])
        ->patch(route('admin.user-approvals.update', $pending), ['action' => 'approve'])
        ->assertRedirect();

    expect($pending->fresh()->registration_status)->toBe('approved');
});

test('screens are told that only admins may change accounts', function () {
    [$tenant, $owner, $teacher] = teacherRestrictionContext();
    $account = accountIn($tenant, Tenant::ROLE_STUDENT, 'approved');

    foreach ([[$teacher, false], [$owner, true]] as [$actor, $allowed]) {
        $this->actingAs($actor)->withSession(['current_tenant_id' => $tenant->id]);

        $this->get(route('admin.users.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('canEditAccounts', $allowed));
        $this->get(route('admin.user-approvals.show', $account))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('canSuspend', $allowed));
    }
});

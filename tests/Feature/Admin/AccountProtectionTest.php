<?php

use App\Models\MadrasaClass;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;

/** @return array{0: Tenant, 1: User} */
function protectionSchool(string $name): array
{
    $tenant = Tenant::create(['name' => $name]);
    $owner = User::factory()->create();
    $tenant->users()->attach($owner->id, ['role' => Tenant::ROLE_OWNER]);

    return [$tenant, $owner];
}

function protectionMember(Tenant $tenant, string $role, array $attributes = []): User
{
    $user = User::factory()->create();
    $user->forceFill($attributes)->save();
    $tenant->users()->attach($user->id, ['role' => $role]);

    return $user;
}

/** @return array<string, mixed> */
function protectionPayload(User $user, array $changes = []): array
{
    return [...['name' => $user->name, 'email' => $user->email, 'phone' => $user->phone], ...$changes];
}

function protectionClassId(Tenant $tenant): int
{
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    return MadrasaClass::create(['name' => 'Class One', 'type' => 'general', 'session' => '2026', 'is_active' => true])->id;
}

function actingInSchool(User $user, Tenant $tenant)
{
    return test()->actingAs($user)->withSession(['current_tenant_id' => $tenant->id]);
}

test('a new madrasa owner cannot take over an account from another madrasa', function () {
    [$victimSchool, $victim] = protectionSchool('Victim School');
    $victim->forceFill(['is_platform_admin' => true])->save();
    [$attackerSchool, $attacker] = protectionSchool('Attacker School');
    $originalEmail = $victim->email;

    actingInSchool($attacker, $attackerSchool)
        ->post(route('tenants.members.store', $attackerSchool), ['email' => $originalEmail, 'role' => Tenant::ROLE_STUDENT]);

    actingInSchool($attacker, $attackerSchool)
        ->patch(route('admin.users.update', $victim), protectionPayload($victim, ['email' => 'attacker@example.com']))
        ->assertNotFound();

    expect($victim->fresh()->email)->toBe($originalEmail)
        ->and($attackerSchool->users()->whereKey($victim->id)->exists())->toBeFalse();
});

test('an admin cannot change another persons login email', function () {
    [$tenant, $owner] = protectionSchool('School');
    $student = protectionMember($tenant, Tenant::ROLE_STUDENT);
    $originalEmail = $student->email;

    actingInSchool($owner, $tenant)
        ->patch(route('admin.users.update', $student), protectionPayload($student, ['email' => 'new@example.com']))
        ->assertSessionHasErrors('email');

    expect($student->fresh()->email)->toBe($originalEmail);
});

test('a teacher cannot change a students login email', function () {
    [$tenant] = protectionSchool('School');
    $teacher = protectionMember($tenant, Tenant::ROLE_STAFF);
    $student = protectionMember($tenant, Tenant::ROLE_STUDENT);
    $originalEmail = $student->email;

    actingInSchool($teacher, $tenant)
        ->patch(route('admin.users.update', $student), protectionPayload($student, ['email' => 'new@example.com']))
        ->assertSessionHasErrors('email');

    expect($student->fresh()->email)->toBe($originalEmail);
});

test('the staff screen cannot change a teachers login email', function () {
    [$tenant, $owner] = protectionSchool('School');
    $teacher = protectionMember($tenant, Tenant::ROLE_STAFF);
    $originalEmail = $teacher->email;

    actingInSchool($owner, $tenant)
        ->patch(route('admin.staff.update', $teacher), [
            'name' => $teacher->name, 'email' => 'new@example.com', 'role' => 'staff', 'class_ids' => [protectionClassId($tenant)],
        ])
        ->assertSessionHasErrors('email');

    expect($teacher->fresh()->email)->toBe($originalEmail);
});

test('an admin cannot edit or remove the owner from the users or staff screens', function () {
    [$tenant, $owner] = protectionSchool('School');
    $admin = protectionMember($tenant, Tenant::ROLE_ADMIN);

    actingInSchool($admin, $tenant)
        ->patch(route('admin.users.update', $owner), protectionPayload($owner, ['name' => 'Changed']))
        ->assertForbidden();
    actingInSchool($admin, $tenant)->delete(route('admin.users.destroy', $owner))->assertForbidden();
    actingInSchool($admin, $tenant)
        ->patch(route('admin.staff.update', $owner), [
            'name' => 'Changed', 'email' => $owner->email, 'role' => 'member', 'class_ids' => [protectionClassId($tenant)],
        ])
        ->assertForbidden();
    actingInSchool($admin, $tenant)->delete(route('admin.staff.destroy', $owner))->assertForbidden();

    expect($owner->fresh()->name)->toBe($owner->name);
    $this->assertDatabaseHas('tenant_user', ['tenant_id' => $tenant->id, 'user_id' => $owner->id, 'role' => Tenant::ROLE_OWNER]);
});

test('a madrasa admin cannot edit or remove a platform admin', function () {
    [$tenant, $owner] = protectionSchool('School');
    $platformAdmin = protectionMember($tenant, Tenant::ROLE_STAFF, ['is_platform_admin' => true]);

    actingInSchool($owner, $tenant)
        ->patch(route('admin.users.update', $platformAdmin), protectionPayload($platformAdmin, ['name' => 'Changed']))
        ->assertForbidden();
    actingInSchool($owner, $tenant)->delete(route('admin.users.destroy', $platformAdmin))->assertForbidden();
    actingInSchool($owner, $tenant)
        ->patch(route('admin.staff.update', $platformAdmin), [
            'name' => 'Changed', 'email' => $platformAdmin->email, 'role' => 'staff', 'class_ids' => [protectionClassId($tenant)],
        ])
        ->assertForbidden();
    actingInSchool($owner, $tenant)->delete(route('admin.staff.destroy', $platformAdmin))->assertForbidden();

    expect($platformAdmin->fresh()->name)->toBe($platformAdmin->name);
});

test('shared accounts keep their name and phone but their local role can change', function () {
    [$tenant, $owner] = protectionSchool('School');
    [$other] = protectionSchool('Other School');
    $shared = protectionMember($tenant, Tenant::ROLE_STAFF);
    $other->users()->attach($shared->id, ['role' => Tenant::ROLE_PARENT]);

    actingInSchool($owner, $tenant)
        ->patch(route('admin.users.update', $shared), protectionPayload($shared, ['name' => 'Changed']))
        ->assertSessionHasErrors('name');
    actingInSchool($owner, $tenant)
        ->patch(route('admin.staff.update', $shared), [
            'name' => 'Changed', 'email' => $shared->email, 'role' => 'staff', 'class_ids' => [protectionClassId($tenant)],
        ])
        ->assertSessionHasErrors('name');
    actingInSchool($owner, $tenant)
        ->patch(route('admin.users.update', $shared), protectionPayload($shared, ['role' => Tenant::ROLE_PARENT]))
        ->assertSessionHasNoErrors();

    expect($shared->fresh()->name)->toBe($shared->name)
        ->and($shared->fresh()->is_parent_account)->toBeFalsy();
    $this->assertDatabaseHas('tenant_user', ['tenant_id' => $tenant->id, 'user_id' => $shared->id, 'role' => Tenant::ROLE_PARENT]);
});

test('removing a registrant of another madrasa does not deactivate the account', function () {
    [$tenant, $owner] = protectionSchool('School');
    [$other] = protectionSchool('Other School');
    $registrant = protectionMember($tenant, Tenant::ROLE_STUDENT, [
        'is_active' => true,
        'registration_status' => 'pending',
        'registration_tenant_id' => $other->id,
    ]);

    actingInSchool($owner, $tenant)->delete(route('admin.users.destroy', $registrant))->assertRedirect();

    expect($registrant->fresh()->is_active)->toBeTrue();
    $this->assertDatabaseMissing('tenant_user', ['tenant_id' => $tenant->id, 'user_id' => $registrant->id]);
});

test('registration review cannot suspend owners, platform admins or shared accounts', function () {
    [$tenant, $owner] = protectionSchool('School');
    [$other] = protectionSchool('Other School');
    $admin = protectionMember($tenant, Tenant::ROLE_ADMIN);
    $registration = ['is_active' => true, 'registration_status' => 'approved', 'registration_tenant_id' => $tenant->id];
    $owner->forceFill([...$registration, 'registration_role' => Tenant::ROLE_STUDENT])->save();
    $platformAdmin = protectionMember($tenant, Tenant::ROLE_STUDENT, [...$registration, 'registration_role' => Tenant::ROLE_STUDENT, 'is_platform_admin' => true]);
    $shared = protectionMember($tenant, Tenant::ROLE_STUDENT, [...$registration, 'registration_role' => Tenant::ROLE_STUDENT]);
    $other->users()->attach($shared->id, ['role' => Tenant::ROLE_PARENT]);
    $suspend = ['action' => 'suspend', 'reason' => 'Test'];

    actingInSchool($admin, $tenant)->patch(route('admin.user-approvals.update', $owner), $suspend)->assertForbidden();
    actingInSchool($admin, $tenant)->patch(route('admin.user-approvals.update', $platformAdmin), $suspend)->assertForbidden();
    actingInSchool($admin, $tenant)->patch(route('admin.user-approvals.update', $shared), $suspend)->assertSessionHasErrors('action');

    expect($owner->fresh()->is_active)->toBeTrue()
        ->and($platformAdmin->fresh()->is_active)->toBeTrue()
        ->and($shared->fresh()->is_active)->toBeTrue();
});

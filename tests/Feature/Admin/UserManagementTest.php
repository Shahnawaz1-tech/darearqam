<?php

use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function userManagementContext(): array
{
    $tenant = Tenant::create(['name' => 'Users School']);
    $admin = User::factory()->create();
    $tenant->users()->attach($admin->id, ['role' => Tenant::ROLE_OWNER]);

    return [$tenant, $admin];
}

test('admin users page combines tenant members and pending requests', function () {
    [$tenant, $admin] = userManagementContext();
    $member = User::factory()->create();
    $tenant->users()->attach($member->id, ['role' => Tenant::ROLE_STAFF]);
    $pending = User::factory()->create([
        'registration_status' => 'pending',
        'registration_role' => Tenant::ROLE_PARENT,
        'registration_tenant_id' => $tenant->id,
    ]);

    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.users.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/users')->has('users.data', 3));
});

test('admin can create an approved tenant account with forced password change', function () {
    [$tenant, $admin] = userManagementContext();
    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.users.store'), [
            'name' => 'New Teacher', 'email' => 'TEACHER@example.com', 'phone' => '03001234567',
            'role' => Tenant::ROLE_STAFF, 'password' => 'Strong!Pass123', 'password_confirmation' => 'Strong!Pass123',
        ])->assertRedirect(route('admin.users.index', absolute: false));

    $user = User::query()->where('email', 'teacher@example.com')->firstOrFail();
    expect($user->registration_status)->toBe('approved')->and($user->must_change_password)->toBeTrue();
    $this->assertDatabaseHas('tenant_user', ['tenant_id' => $tenant->id, 'user_id' => $user->id, 'role' => Tenant::ROLE_STAFF]);
});

test('teacher can manage users inside their tenant', function () {
    [$tenant] = userManagementContext();
    $teacher = User::factory()->create();
    $tenant->users()->attach($teacher->id, ['role' => Tenant::ROLE_STAFF]);

    $this->actingAs($teacher)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.users.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/users'));

    $this->actingAs($teacher)->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.users.store'), [
            'name' => 'Teacher Created Student',
            'email' => 'teacher-created-student@example.com',
            'role' => Tenant::ROLE_STUDENT,
            'password' => 'Strong!Pass123',
            'password_confirmation' => 'Strong!Pass123',
        ])
        ->assertRedirect(route('admin.users.index', absolute: false));

    $created = User::query()->where('email', 'teacher-created-student@example.com')->firstOrFail();
    $this->assertDatabaseHas('tenant_user', [
        'tenant_id' => $tenant->id,
        'user_id' => $created->id,
        'role' => Tenant::ROLE_STUDENT,
    ]);
});

test('teacher cannot list update or remove privileged tenant accounts', function () {
    [$tenant] = userManagementContext();
    $teacher = User::factory()->create();
    $owner = User::factory()->create([
        'registration_role' => Tenant::ROLE_STUDENT,
        'registration_tenant_id' => $tenant->id,
    ]);
    $tenant->users()->attach($teacher->id, ['role' => Tenant::ROLE_STAFF]);
    $tenant->users()->attach($owner->id, ['role' => Tenant::ROLE_OWNER]);

    $this->actingAs($teacher)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.users.index'))
        ->assertOk()
        ->assertDontSee($owner->email);

    $this->actingAs($teacher)->withSession(['current_tenant_id' => $tenant->id])
        ->patch(route('admin.users.update', $owner), [
            'name' => 'Changed Owner', 'email' => $owner->email,
        ])
        ->assertForbidden();

    $this->actingAs($teacher)->withSession(['current_tenant_id' => $tenant->id])
        ->delete(route('admin.users.destroy', $owner))
        ->assertForbidden();
});

test('admin can update a tenant member role and remove only the current school membership', function () {
    [$tenant, $admin] = userManagementContext();
    $otherTenant = Tenant::create(['name' => 'Other School']);
    $user = User::factory()->create();
    $tenant->users()->attach($user->id, ['role' => Tenant::ROLE_STAFF]);
    $otherTenant->users()->attach($user->id, ['role' => Tenant::ROLE_PARENT]);

    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->patch(route('admin.users.update', $user), [
            'name' => $user->name, 'email' => $user->email, 'phone' => $user->phone, 'role' => Tenant::ROLE_PARENT,
        ])->assertRedirect(route('admin.users.index', absolute: false));
    $this->assertDatabaseHas('tenant_user', ['tenant_id' => $tenant->id, 'user_id' => $user->id, 'role' => Tenant::ROLE_PARENT]);

    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->delete(route('admin.users.destroy', $user))->assertRedirect(route('admin.users.index', absolute: false));
    $this->assertDatabaseMissing('tenant_user', ['tenant_id' => $tenant->id, 'user_id' => $user->id]);
    $this->assertDatabaseHas('tenant_user', ['tenant_id' => $otherTenant->id, 'user_id' => $user->id, 'role' => Tenant::ROLE_PARENT]);
    expect($user->fresh()->is_active)->toBeTrue();
});

test('admin cannot manage users outside their tenant', function () {
    [$tenant, $admin] = userManagementContext();
    $otherTenant = Tenant::create(['name' => 'Private School']);
    $user = User::factory()->create();
    $otherTenant->users()->attach($user->id, ['role' => Tenant::ROLE_STAFF]);

    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->patch(route('admin.users.update', $user), [
            'name' => 'Attempted edit', 'email' => $user->email, 'role' => Tenant::ROLE_PARENT,
        ])->assertNotFound();
});

test('users page links approved student accounts with pending admission to their own form', function () {
    [$tenant, $admin] = userManagementContext();
    $studentUser = User::factory()->create([
        'registration_status' => 'approved',
        'registration_role' => Tenant::ROLE_STUDENT,
        'registration_tenant_id' => $tenant->id,
    ]);
    $tenant->users()->attach($studentUser->id, ['role' => Tenant::ROLE_STUDENT]);

    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.users.index'));
    $student = Student::create([
        'user_id' => $studentUser->id,
        'name' => $studentUser->name,
        'email' => $studentUser->email,
        'gender' => 'other',
        'status' => 'pending_admission',
    ]);

    $response = $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.users.index'));
    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('canManageAdmissions', true)
        ->where('users.data', fn ($rows): bool => collect($rows)->contains(
            fn (array $row): bool => $row['id'] === $studentUser->id && $row['admission_student_id'] === $student->id,
        )));

    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.admission.create', ['student_id' => $student->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('admissionStudent.id', $student->id));
});

test('a teacher sees student and parent accounts but not staff in the user list', function () {
    [$tenant] = userManagementContext();
    $teacher = User::factory()->create();
    $student = User::factory()->create(['email' => 'listed-student@example.com']);
    $parent = User::factory()->create(['email' => 'listed-parent@example.com']);
    $colleague = User::factory()->create(['email' => 'colleague@example.com']);
    $tenant->users()->attach($teacher->id, ['role' => Tenant::ROLE_STAFF]);
    $tenant->users()->attach($student->id, ['role' => Tenant::ROLE_STUDENT]);
    $tenant->users()->attach($parent->id, ['role' => Tenant::ROLE_PARENT]);
    $tenant->users()->attach($colleague->id, ['role' => Tenant::ROLE_STAFF]);

    $this->actingAs($teacher)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.users.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('counts.total', 2)
            ->where('users.data', fn ($rows): bool => collect($rows)->pluck('email')->sort()->values()->all()
                === ['listed-parent@example.com', 'listed-student@example.com']));
});

test('the user list can be filtered by the role held in this madrasa', function () {
    [$tenant, $admin] = userManagementContext();
    $parent = User::factory()->create(['email' => 'filtered-parent@example.com']);
    $student = User::factory()->create();
    $tenant->users()->attach($parent->id, ['role' => Tenant::ROLE_PARENT]);
    $tenant->users()->attach($student->id, ['role' => Tenant::ROLE_STUDENT]);

    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.users.index', ['role' => Tenant::ROLE_PARENT]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('users.data', 1)
            ->where('users.data.0.email', 'filtered-parent@example.com'));
});

test('each tab of the user list says how many it holds', function () {
    [$tenant, $owner] = userManagementContext();
    foreach ([Tenant::ROLE_ADMIN, Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER, Tenant::ROLE_PARENT, Tenant::ROLE_STUDENT] as $role) {
        member($tenant, $role);
    }
    // Asked to be a student, and was taken in as a teacher: counted once, as a teacher.
    $teacher = member($tenant, Tenant::ROLE_STAFF);
    $teacher->forceFill(['registration_role' => Tenant::ROLE_STUDENT, 'registration_status' => 'approved', 'registration_tenant_id' => $tenant->id])->save();
    User::factory()->create(['registration_status' => 'pending', 'registration_role' => Tenant::ROLE_PARENT, 'registration_tenant_id' => $tenant->id]);
    member(Tenant::create(['name' => 'Elsewhere']), Tenant::ROLE_STUDENT);

    openAs($owner, $tenant)->get(route('admin.users.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('groups.all', 8)->where('groups.management', 2)->where('groups.staff', 3)->where('groups.parent', 2)->where('groups.student', 1));
    $this->get(route('admin.users.index', ['role' => 'staff']))->assertInertia(fn (Assert $page) => $page->has('users.data', 3)->where('groups.all', 8));
    // A word that means nothing here shows everybody.
    $this->get(route('admin.users.index', ['role' => 'king', 'status' => 'gone']))->assertInertia(fn (Assert $page) => $page
        ->has('users.data', 8)->where('filters', ['search' => '', 'role' => '', 'status' => '']));
});

test('only an owner is offered to remove an admin, and nobody to remove themselves', function () {
    [$tenant, $owner] = userManagementContext();
    [$admin, $second, $teacher] = [member($tenant, Tenant::ROLE_ADMIN), member($tenant, Tenant::ROLE_ADMIN), member($tenant, Tenant::ROLE_STAFF)];
    $offered = function (User $by) use ($tenant): array {
        $page = openAs($by, $tenant)->get(route('admin.users.index'))->assertOk()->viewData('page');

        return collect($page['props']['users']['data'])->where('can_remove', true)->pluck('id')->sort()->values()->all();
    };

    expect($offered($owner))->toBe([$admin->id, $second->id, $teacher->id])
        ->and($offered($admin))->toBe([$teacher->id])
        ->and($offered($teacher))->toBe([]);
});

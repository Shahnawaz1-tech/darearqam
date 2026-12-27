<?php

use App\Models\Branch;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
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

test('an account made by the office can sign in at once, one made by a teacher is confirmed by email first', function () {
    Notification::fake();
    [$tenant, $owner] = userManagementContext();
    $make = function (User $by, string $email) use ($tenant): User {
        openAs($by, $tenant)->post(route('admin.users.store'), [
            'name' => 'New Parent', 'email' => $email, 'role' => Tenant::ROLE_PARENT, 'password' => 'Strong!Pass123', 'password_confirmation' => 'Strong!Pass123',
        ])->assertSessionHasNoErrors();

        return User::query()->where('email', $email)->firstOrFail();
    };
    $byOffice = $make($owner, 'office-made@example.com');
    $byTeacher = $make(member($tenant, Tenant::ROLE_STAFF), 'teacher-made@example.com');

    Notification::assertNothingSentTo($byOffice);
    Notification::assertSentTo($byTeacher, VerifyEmail::class);
    openAs($byOffice, $tenant)->get(route('security.edit'))->assertOk();
    openAs($byTeacher, $tenant)->get(route('security.edit'))->assertRedirect(route('verification.notice'));
});

test('nobody is offered a button that the server refuses', function () {
    [$tenant, $owner] = userManagementContext();
    $waiting = User::factory()->create(['registration_status' => 'pending', 'registration_role' => Tenant::ROLE_PARENT, 'registration_tenant_id' => $tenant->id]);
    $parent = member($tenant, Tenant::ROLE_PARENT);
    $admin = member($tenant, Tenant::ROLE_ADMIN);
    $teacher = member($tenant, Tenant::ROLE_STAFF);
    $branch = Branch::query()->create(['tenant_id' => $tenant->id, 'name' => 'City']);
    $head = member($tenant, Tenant::ROLE_BRANCH_ADMIN);
    foreach ([$head, $teacher] as $person) {
        giveBranch($person, $branch);
    }
    $props = fn (User $by): array => openAs($by, $tenant)->get(route('admin.users.index'))->assertOk()->viewData('page')['props'];
    $can = fn (User $by, User $about, string $what): bool => collect($props($by)['users']['data'])->firstWhere('id', $about->id)[$what];

    // Somebody who waits is answered. There is nothing to edit or remove before that.
    expect($can($owner, $waiting, 'can_review'))->toBeTrue()
        ->and($can($owner, $waiting, 'can_edit'))->toBeFalse()
        ->and($can($owner, $waiting, 'can_remove'))->toBeFalse()
        ->and($can($owner, $parent, 'can_review'))->toBeFalse()
        ->and($can($owner, $parent, 'can_edit'))->toBeTrue()
        ->and($can($admin, $owner, 'can_edit'))->toBeFalse()
        ->and($can($teacher, $waiting, 'can_review'))->toBeTrue()
        ->and($can($teacher, $parent, 'can_edit'))->toBeFalse();

    // A branch admin reads the list only, and the server agrees.
    expect(collect($props($head))->only(['canCreate', 'canEditAccounts', 'canReview'])->all())->toBe(['canEditAccounts' => false, 'canCreate' => false, 'canReview' => false])
        ->and($can($head, $teacher, 'can_edit'))->toBeFalse()
        ->and($can($head, $teacher, 'can_remove'))->toBeFalse()
        ->and($can($head, $teacher, 'has_registration'))->toBeFalse();
    openAs($head, $tenant)->patch(route('admin.users.update', $teacher), ['name' => 'Changed', 'email' => $teacher->email])->assertForbidden();
    openAs($head, $tenant)->post(route('admin.users.store'), [])->assertForbidden();
    expect(collect($props($teacher))->only(['canCreate', 'canEditAccounts'])->all())->toBe(['canEditAccounts' => false, 'canCreate' => true]);
});

test('whoever cannot open the madrasa is counted and found as stopped, however that was done', function () {
    [$tenant, $owner] = userManagementContext();
    $works = member($tenant, Tenant::ROLE_STAFF);
    $left = member($tenant, Tenant::ROLE_STAFF);
    $tenant->users()->updateExistingPivot($left->id, ['suspended_at' => now(), 'suspension_reason' => 'Left the madrasa']);
    $suspended = member($tenant, Tenant::ROLE_PARENT);
    $suspended->forceFill(['registration_status' => 'suspended', 'registration_tenant_id' => $tenant->id, 'suspension_reason' => 'Asked to', 'is_active' => false])->save();
    $switchedOff = member($tenant, Tenant::ROLE_STUDENT);
    $switchedOff->forceFill(['is_active' => false])->save();
    // Stopped in another madrasa says nothing about this one.
    $elsewhere = Tenant::create(['name' => 'Elsewhere']);
    $elsewhere->users()->attach($works->id, ['role' => Tenant::ROLE_STAFF, 'suspended_at' => now()]);
    $page = fn (string $status): array => openAs($owner, $tenant)->get(route('admin.users.index', ['status' => $status]))->assertOk()->viewData('page')['props'];
    $ids = fn (string $status): array => collect($page($status)['users']['data'])->pluck('id')->sort()->values()->all();

    expect($ids('suspended'))->toBe([$left->id, $suspended->id, $switchedOff->id])
        ->and($ids('approved'))->toBe([$owner->id, $works->id])
        ->and($page('')['counts'])->toBe(['total' => 5, 'pending' => 0, 'approved' => 2, 'rejected' => 0, 'suspended' => 3])
        ->and(collect($page('suspended')['users']['data'])->pluck('stop_reason', 'id')->all())
        ->toEqual([$left->id => 'Left the madrasa', $suspended->id => 'Asked to', $switchedOff->id => null]);
});

test('saving goes back to the list as it was being read, and to no other address', function () {
    [$tenant, $owner] = userManagementContext();
    $parent = member($tenant, Tenant::ROLE_PARENT);
    $asked = ['role' => 'parent', 'search' => $parent->email];
    $change = ['name' => 'Khadija Noor', 'email' => $parent->email, 'role' => Tenant::ROLE_PARENT];
    $from = fn (string $url) => openAs($owner, $tenant)->from($url);

    $from(route('admin.users.index', [...$asked, 'page' => 2, 'other' => 'x']))->patch(route('admin.users.update', $parent), $change)
        ->assertRedirect(route('admin.users.index', [...$asked, 'page' => 2]));
    foreach ([route('dashboard', ['role' => 'parent']), 'https://elsewhere.test/list?role=parent'] as $other) {
        $from($other)->patch(route('admin.users.update', $parent), $change)->assertRedirect(route('admin.users.index'));
    }
    // The page may have held nobody but the one who was removed.
    $from(route('admin.users.index', [...$asked, 'page' => 2]))->delete(route('admin.users.destroy', $parent))
        ->assertRedirect(route('admin.users.index', $asked));
});

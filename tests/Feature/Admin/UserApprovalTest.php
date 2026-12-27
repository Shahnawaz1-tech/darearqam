<?php

use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Auth\Events\Verified;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

function userApprovalContext(): array
{
    $tenant = Tenant::create(['name' => 'Dar-e-Arqam']);
    $admin = User::factory()->create();
    $tenant->users()->attach($admin->id, ['role' => Tenant::ROLE_OWNER]);
    $user = User::factory()->create([
        'registration_status' => 'pending',
        'registration_role' => Tenant::ROLE_PARENT,
        'registration_tenant_id' => $tenant->id,
    ]);

    return [$tenant, $admin, $user];
}

test('authorized tenant admin approves a pending registration and records the decision', function () {
    [$tenant, $admin, $user] = userApprovalContext();

    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->patch(route('admin.user-approvals.update', $user), ['action' => 'approve'])
        ->assertRedirect(route('admin.users.index', absolute: false));

    $this->assertDatabaseHas('users', [
        'id' => $user->id, 'registration_status' => 'approved', 'approved_by' => $admin->id,
    ]);
    $this->assertDatabaseHas('tenant_user', ['tenant_id' => $tenant->id, 'user_id' => $user->id, 'role' => Tenant::ROLE_PARENT]);
    $this->assertDatabaseHas('user_approval_logs', [
        'user_id' => $user->id, 'performed_by' => $admin->id, 'action' => 'approve', 'new_status' => 'approved',
    ]);
});

test('teacher can review registrations for their own tenant', function () {
    [$tenant, , $user] = userApprovalContext();
    $teacher = User::factory()->create();
    $tenant->users()->attach($teacher->id, ['role' => Tenant::ROLE_STAFF]);

    $this->actingAs($teacher)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.user-approvals.index'))
        ->assertOk();

    $this->actingAs($teacher)->withSession(['current_tenant_id' => $tenant->id])
        ->patch(route('admin.user-approvals.update', $user), ['action' => 'approve'])
        ->assertRedirect(route('admin.user-approvals.index', absolute: false));

    $this->assertDatabaseHas('users', ['id' => $user->id, 'registration_status' => 'approved']);
});

test('teacher cannot review a privileged tenant account with a stale student registration role', function () {
    [$tenant] = userApprovalContext();
    $teacher = User::factory()->create();
    $owner = User::factory()->create([
        'registration_status' => 'pending',
        'registration_role' => Tenant::ROLE_STUDENT,
        'registration_tenant_id' => $tenant->id,
    ]);
    $tenant->users()->attach($teacher->id, ['role' => Tenant::ROLE_STAFF]);
    $tenant->users()->attach($owner->id, ['role' => Tenant::ROLE_OWNER]);

    $this->actingAs($teacher)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.user-approvals.index'))
        ->assertOk()
        ->assertDontSee($owner->email);

    $this->actingAs($teacher)->withSession(['current_tenant_id' => $tenant->id])
        ->patch(route('admin.user-approvals.update', $owner), ['action' => 'approve'])
        ->assertForbidden();
});

test('approving a student request provisions an admission profile so the student portal does not 403', function () {
    $tenant = Tenant::create(['name' => 'Dar-e-Arqam']);
    $admin = User::factory()->create();
    $tenant->users()->attach($admin->id, ['role' => Tenant::ROLE_OWNER]);
    $student = User::factory()->create([
        'name' => 'Student Account',
        'email' => 'student@example.com',
        'registration_status' => 'pending',
        'registration_role' => Tenant::ROLE_STUDENT,
        'registration_tenant_id' => $tenant->id,
    ]);

    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->patch(route('admin.user-approvals.update', $student), ['action' => 'approve'])
        ->assertRedirect(route('admin.users.index', absolute: false));

    $this->assertDatabaseHas('students', [
        'tenant_id' => $tenant->id,
        'user_id' => $student->id,
        'email' => $student->email,
        'status' => 'pending_admission',
    ]);
});

test('verified student can sign in to the student portal after admin approval', function () {
    Notification::fake();
    $tenant = Tenant::create(['name' => 'Dar-e-Arqam']);
    $admin = User::factory()->create();
    $tenant->users()->attach($admin->id, ['role' => Tenant::ROLE_OWNER]);
    $student = User::factory()->unverified()->create([
        'registration_status' => 'pending',
        'registration_role' => Tenant::ROLE_STUDENT,
        'registration_tenant_id' => $tenant->id,
    ]);

    Event::fake([Verified::class]);
    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => $student->id, 'hash' => sha1($student->email)],
        absolute: false,
    );

    $this->get($verificationUrl)
        ->assertRedirect(route('registration.success', absolute: false));
    expect($student->fresh()->hasVerifiedEmail())->toBeTrue();
    Event::assertDispatched(Verified::class);

    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->patch(route('admin.user-approvals.update', $student), ['action' => 'approve'])
        ->assertRedirect(route('admin.users.index', absolute: false));

    $this->post(route('logout'))->assertRedirect(route('home'));
    app(TenantContext::class)->initialize(new Collection, null);
    $this->post(route('login.store'), ['email' => $student->email, 'password' => 'password'])
        ->assertRedirect(route('dashboard', absolute: false));
    $this->get(route('dashboard'))->assertRedirect(route('student.dashboard', absolute: false));
    $this->get(route('student.dashboard'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('student/pending-admission'));
});

test('rejecting a registration requires a reason and records the actor', function () {
    [$tenant, $admin, $user] = userApprovalContext();
    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->patch(route('admin.user-approvals.update', $user), ['action' => 'reject'])
        ->assertSessionHasErrors('reason');
    $this->assertDatabaseHas('users', ['id' => $user->id, 'registration_status' => 'pending']);

    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->patch(route('admin.user-approvals.update', $user), ['action' => 'reject', 'reason' => 'Please contact the office.'])
        ->assertRedirect();
    $this->assertDatabaseHas('users', ['id' => $user->id, 'registration_status' => 'rejected', 'rejected_by' => $admin->id]);
});

test('non administrators cannot view or change tenant registrations', function () {
    [$tenant, , $user] = userApprovalContext();
    $ordinary = User::factory()->create();
    $tenant->users()->attach($ordinary->id, ['role' => Tenant::ROLE_STUDENT]);
    $this->actingAs($ordinary)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.user-approvals.index'))->assertForbidden();
});

test('the approvals page opens with those who wait, and counts the others', function () {
    [$tenant, $admin, $waiting] = userApprovalContext();
    $registered = fn (string $status, int $madrasa) => User::factory()->create([
        'registration_status' => $status, 'registration_role' => Tenant::ROLE_STUDENT, 'registration_tenant_id' => $madrasa, 'phone' => $status === 'rejected' ? '03001112223' : null,
    ]);
    $approved = $registered('approved', $tenant->id);
    $rejected = $registered('rejected', $tenant->id);
    $registered('pending', Tenant::create(['name' => 'Elsewhere'])->id);
    $shown = fn (array $query = []): array => collect($this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.user-approvals.index', $query))->assertOk()->viewData('page')['props']['users']['data'])->pluck('id')->sort()->values()->all();

    expect($shown())->toBe([$waiting->id])
        ->and($shown(['status' => 'all']))->toBe([$waiting->id, $approved->id, $rejected->id])
        ->and($shown(['status' => 'all', 'search' => '0300111']))->toBe([$rejected->id])
        ->and($shown(['status' => 'all', 'role' => Tenant::ROLE_PARENT]))->toBe([$waiting->id]);
    $this->get(route('admin.user-approvals.index'))->assertInertia(fn ($page) => $page
        ->where('counts', ['all' => 3, 'pending' => 1, 'approved' => 1, 'rejected' => 1, 'suspended' => 0]));
});

test('the menu says how many wait, and never more than the page shows this person', function () {
    [$tenant, $admin] = userApprovalContext();
    $registered = fn (string $role, string $status = 'pending', ?int $madrasa = null) => User::factory()->create([
        'registration_status' => $status, 'registration_role' => $role, 'registration_tenant_id' => $madrasa ?? $tenant->id,
    ]);
    $registered(Tenant::ROLE_STAFF);
    $registered(Tenant::ROLE_STUDENT, 'approved');
    $registered(Tenant::ROLE_STUDENT, 'pending', Tenant::create(['name' => 'Elsewhere'])->id);
    $person = function (string $role) use ($tenant): User {
        $user = User::factory()->create();
        $tenant->users()->attach($user->id, ['role' => $role]);

        return $user;
    };
    $counted = fn (User $by, string $page): int => $this->actingAs($by)->withSession(['current_tenant_id' => $tenant->id])
        ->get($page)->assertOk()->viewData('page')['props']['waitingRegistrations'];
    $approvals = route('admin.user-approvals.index');

    expect($counted($admin, $approvals))->toBe(2)
        // A teacher does not decide about a colleague.
        ->and($counted($person(Tenant::ROLE_STAFF), $approvals))->toBe(1)
        ->and($counted($person(Tenant::ROLE_BRANCH_ADMIN), route('admin.users.index')))->toBe(0)
        ->and($counted($person(Tenant::ROLE_PARENT), route('parent.dashboard')))->toBe(0);
    $this->actingAs($admin)->get($approvals)->assertInertia(fn ($page) => $page->has('users.data', 2));
});

test('the registration page says who decided, when and why', function () {
    [$tenant, $admin, $user] = userApprovalContext();
    $user->forceFill(['email_verified_at' => null])->save();
    $as = fn () => $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id]);
    $as()->get(route('admin.user-approvals.index'))->assertInertia(fn ($page) => $page
        ->where('users.data.0.email_confirmed', false)->where('users.data.0.reason', null));
    $this->travelTo(now()->startOfSecond());
    $as()->patch(route('admin.user-approvals.update', $user), ['action' => 'reject', 'reason' => 'Please contact the office.']);

    $as()->get(route('admin.user-approvals.show', $user))->assertOk()->assertInertia(fn ($page) => $page
        ->component('admin/user-approval-detail')
        ->where('user.reason', 'Please contact the office.')
        ->where('history.0.by', $admin->name)
        ->where('history.0.new_status', 'rejected')
        // In UTC and saying so, or the browser would show it hours off.
        ->where('history.0.created_at', now()->toISOString()));
    $as()->get(route('admin.user-approvals.index', ['status' => 'rejected']))
        ->assertInertia(fn ($page) => $page->where('users.data.0.reason', 'Please contact the office.'));
});

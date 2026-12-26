<?php

use App\Models\Branch;
use App\Models\MadrasaClass;
use App\Models\Plan;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\TenantInvitation;
use App\Models\User;
use App\Services\PlanLimits;
use App\Services\SubscriptionSettings;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Notification::fake();
    $this->owner = User::factory()->create();
    $this->madrasa = Tenant::create(['name' => 'North Madrasa']);
    $this->madrasa->users()->attach($this->owner->id, ['role' => Tenant::ROLE_OWNER]);
});

/** @param array<string, int|null> $limits */
function limitMadrasa(Tenant $madrasa, array $limits): Plan
{
    $plan = Plan::create(['name' => 'Small '.Plan::query()->count(), 'is_active' => true, ...$limits]);
    $madrasa->forceFill(['plan_id' => $plan->id])->save();

    return $plan;
}

function staffUsed(Tenant $madrasa): int
{
    return app(PlanLimits::class)->used($madrasa->id, PlanLimits::STAFF);
}

/** @param array<string, mixed> $change */
function newLogin(string $email, string $role, array $change = []): array
{
    return ['name' => 'New Person', 'email' => $email, 'role' => $role, 'password' => 'Strong!Pass123', 'password_confirmation' => 'Strong!Pass123', ...$change];
}

test('a full plan refuses another staff login on every way to add one, and leaves no half-made account', function () {
    limitMadrasa($this->madrasa, ['staff_limit' => 1]);
    member($this->madrasa, Tenant::ROLE_STAFF);
    $parent = member($this->madrasa, Tenant::ROLE_PARENT);
    openAs($this->owner, $this->madrasa);
    $people = User::query()->count();
    $class = owned($this->madrasa, MadrasaClass::class, ['name' => 'Hifz', 'session' => '2026', 'is_active' => true]);

    $this->post(route('admin.staff.store'), ['name' => 'Teacher', 'email' => 'teacher@example.com', 'class_ids' => [$class->id]])->assertSessionHasErrors('staff_limit');
    $this->post(route('admin.users.store'), newLogin('clerk@example.com', Tenant::ROLE_ACCOUNTANT))->assertSessionHasErrors('staff_limit');
    $this->patch(route('tenants.members.update', [$this->madrasa, $parent]), ['role' => Tenant::ROLE_ADMIN])->assertSessionHasErrors('staff_limit');
    expect(User::query()->count())->toBe($people)->and(staffUsed($this->madrasa))->toBe(1);

    // Parents and students do not work there.
    $this->post(route('admin.users.store'), newLogin('parent@example.com', Tenant::ROLE_PARENT))->assertSessionHasNoErrors();
    expect(User::query()->count())->toBe($people + 1);
});

test('a waiting registration and an invitation wait for a free place', function () {
    $plan = limitMadrasa($this->madrasa, ['staff_limit' => 1]);
    member($this->madrasa, Tenant::ROLE_STAFF);
    $waiting = User::factory()->create();
    $waiting->forceFill(['registration_status' => 'pending', 'registration_role' => Tenant::ROLE_STAFF, 'registration_tenant_id' => $this->madrasa->id])->save();
    $invited = User::factory()->create();
    $invitation = TenantInvitation::query()->create(['tenant_id' => $this->madrasa->id, 'email' => $invited->email, 'role' => Tenant::ROLE_STAFF, 'invited_by' => $this->owner->id, 'expires_at' => now()->addWeek()]);

    openAs($this->owner, $this->madrasa)->patch(route('admin.user-approvals.update', $waiting), ['action' => 'approve'])->assertSessionHasErrors('staff_limit');
    expect($waiting->fresh()->registration_status)->toBe('pending');
    $this->actingAs($invited)->post(route('invitations.accept', $invitation))->assertSessionHasErrors('staff_limit');
    expect($invitation->fresh()->accepted_at)->toBeNull()->and($invited->tenants()->exists())->toBeFalse();

    $plan->update(['staff_limit' => 3]);
    $this->post(route('invitations.accept', $invitation))->assertSessionHasNoErrors();
    openAs($this->owner, $this->madrasa)->patch(route('admin.user-approvals.update', $waiting), ['action' => 'approve'])->assertSessionHasNoErrors();
    expect(staffUsed($this->madrasa))->toBe(3);
});

test('a stopped login frees its place, and needs one to come back', function () {
    limitMadrasa($this->madrasa, ['staff_limit' => 2]);
    $first = member($this->madrasa, Tenant::ROLE_STAFF);
    $second = member($this->madrasa, Tenant::ROLE_STAFF);
    $second->forceFill(['registration_tenant_id' => $this->madrasa->id])->save();
    openAs($this->owner, $this->madrasa);

    // Its access to this madrasa, or its whole account.
    $this->patch(route('admin.users.access', $first), ['action' => 'stop', 'reason' => 'On leave'])->assertSessionHasNoErrors();
    $this->patch(route('admin.user-approvals.update', $second), ['action' => 'suspend', 'reason' => 'On leave'])->assertSessionHasNoErrors();
    expect(staffUsed($this->madrasa))->toBe(0);
    member($this->madrasa, Tenant::ROLE_STAFF);
    member($this->madrasa, Tenant::ROLE_ACCOUNTANT);

    $this->patch(route('admin.users.access', $first), ['action' => 'restore'])->assertSessionHasErrors('staff_limit');
    $this->patch(route('admin.user-approvals.update', $second), ['action' => 'reactivate'])->assertSessionHasErrors('staff_limit');
    expect($second->fresh()->is_active)->toBeFalse()->and(staffUsed($this->madrasa))->toBe(2);

    $this->madrasa->forceFill(['staff_limit_override' => 4])->save();
    $this->patch(route('admin.users.access', $first), ['action' => 'restore'])->assertSessionHasNoErrors();
    $this->patch(route('admin.user-approvals.update', $second), ['action' => 'reactivate'])->assertSessionHasNoErrors();
    expect(staffUsed($this->madrasa))->toBe(4);
});

test('people who already work there keep working when the plan is full', function () {
    $teacher = member($this->madrasa, Tenant::ROLE_STAFF);
    member($this->madrasa, Tenant::ROLE_ACCOUNTANT);
    limitMadrasa($this->madrasa, ['staff_limit' => 1]);
    openAs($this->owner, $this->madrasa);

    // Another kind of work is no new place, and the madrasa can still change hands.
    $this->patch(route('tenants.members.update', [$this->madrasa, $teacher]), ['role' => Tenant::ROLE_ADMIN])->assertSessionHasNoErrors();
    $this->patch(route('tenants.members.update', [$this->madrasa, $teacher]), ['role' => Tenant::ROLE_OWNER])->assertSessionHasNoErrors();
    expect($this->madrasa->owners()->modelKeys())->toBe([$teacher->id])
        ->and($this->madrasa->users()->whereKey($this->owner->id)->sole()->pivot->role)->toBe(Tenant::ROLE_ADMIN);
});

test('only active branches take a place', function () {
    limitMadrasa($this->madrasa, ['branch_limit' => 1]);
    openAs($this->owner, $this->madrasa);
    $add = fn (string $name, bool $active) => $this->post(route('admin.branches.store'), ['name' => $name, 'is_active' => $active]);

    $add('Main', true)->assertSessionHasNoErrors();
    $add('Second', true)->assertSessionHasErrors('branch_limit');
    $add('Second', false)->assertSessionHasNoErrors();
    [$main, $second] = Branch::query()->withoutGlobalScope(TenantScope::class)->orderBy('id')->get()->all();
    $this->patch(route('admin.branches.update', $second), ['name' => 'Second', 'is_active' => true])->assertSessionHasErrors('branch_limit');
    expect($second->fresh()->is_active)->toBeFalse();
    // A full plan does not stop other changes, and a closed branch makes room.
    $this->patch(route('admin.branches.update', $main), ['name' => 'City', 'is_active' => true])->assertSessionHasNoErrors();
    $this->patch(route('admin.branches.update', $main), ['name' => 'City', 'is_active' => false])->assertSessionHasNoErrors();
    $this->patch(route('admin.branches.update', $second), ['name' => 'Second', 'is_active' => true])->assertSessionHasNoErrors();

    // Another madrasa has its own limit.
    $other = Tenant::create(['name' => 'Other']);
    expect(owned($other, Branch::class, ['name' => 'Main', 'is_active' => true])->exists)->toBeTrue()
        ->and(app(PlanLimits::class)->used($this->madrasa->id, PlanLimits::BRANCH))->toBe(1);
});

test('its own number comes first, then the plan, then the trial', function () {
    $platform = User::factory()->create();
    $platform->forceFill(['is_platform_admin' => true])->save();
    $this->actingAs($platform)->put(route('platform.plans.settings'), ['trial_days' => 30, 'grace_days' => 7, 'trial_staff_limit' => 5, 'trial_branch_limit' => 1])->assertSessionHasNoErrors();
    expect(app(SubscriptionSettings::class)->get())->toMatchArray(['trial_student_limit' => null, 'trial_staff_limit' => 5, 'trial_branch_limit' => 1]);
    $limits = fn (): array => array_map(fn (string $kind): ?int => $this->madrasa->fresh()->planLimit($kind), PlanLimits::KINDS);

    expect($limits())->toBe([null, null, null]);
    $this->madrasa->forceFill(['is_trial' => true])->save();
    expect($limits())->toBe([null, 5, 1]);
    limitMadrasa($this->madrasa, ['student_limit' => 100, 'staff_limit' => 10]);
    expect($limits())->toBe([100, 10, null]);
    $this->madrasa->forceFill(['staff_limit_override' => 12, 'branch_limit_override' => 4])->save();
    expect($limits())->toBe([100, 12, 4]);

    $this->get(route('platform.madrasas.show', $this->madrasa))->assertInertia(fn (Assert $page) => $page
        ->where('madrasa.staff_limit', 12)->where('madrasa.branch_limit', 4)->where('usage.staff', 0));
});

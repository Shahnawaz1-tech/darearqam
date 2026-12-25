<?php

use App\Models\Branch;
use App\Models\Plan;
use App\Models\PlatformAuditLog;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\MadrasaStatusNotification;
use App\Services\SubscriptionSettings;
use App\Support\Homepage\PublicTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Notification::fake();
    $this->travelTo(now()->setDate(2026, 12, 23)->setTime(8, 0));
    $this->platform = User::factory()->create();
    $this->platform->forceFill(['is_platform_admin' => true])->save();
    $this->owner = User::factory()->create();
    $this->madrasa = Tenant::create(['name' => 'North Madrasa']);
    $this->madrasa->users()->attach($this->owner->id, ['role' => Tenant::ROLE_OWNER]);
});

function applyForMadrasa(array $changes = []): TestResponse
{
    return test()->post(route('madrasa-application.store'), [
        'madrasa_name' => 'Jamia Arqam', 'city' => 'Karak', 'name' => 'Umer Khan',
        'email' => 'Founder@Example.com', 'phone' => '03001234567',
        'password' => 'Strong!Pass123', 'password_confirmation' => 'Strong!Pass123', ...$changes,
    ]);
}

function setSubscription(Tenant $madrasa, array $data): void
{
    $madrasa->forceFill($data)->save();
}

function addActiveStudents(Tenant $madrasa, int $count): void
{
    PublicTenant::run($madrasa, function () use ($count): void {
        for ($i = 0; $i < $count; $i++) {
            Student::create(['name' => 'Student '.fake()->unique()->numerify('#####'), 'status' => 'active']);
        }
    });
}

test('a madrasa application opens nothing until the platform approves it', function () {
    applyForMadrasa()->assertRedirect(route('registration.success'));

    $applicant = User::query()->where('email', 'founder@example.com')->sole();
    $madrasa = Tenant::query()->where('name', 'Jamia Arqam')->sole();
    expect($madrasa->status)->toBe('pending')
        ->and($madrasa->city)->toBe('Karak')
        ->and($madrasa->applied_by_id)->toBe($applicant->id)
        ->and($madrasa->users()->exists())->toBeFalse()
        ->and($applicant->registration_status)->toBe('pending');
    $this->assertGuest();
    Notification::assertSentTo($this->platform, MadrasaStatusNotification::class);

    $this->post(route('login.store'), ['email' => 'founder@example.com', 'password' => 'Strong!Pass123'])->assertSessionHasErrors('email');
    $this->assertGuest();

    $this->actingAs($this->platform)->patch(route('platform.madrasas.status', $madrasa), ['action' => 'approve'])->assertSessionHasNoErrors();
    $madrasa->refresh();
    expect($madrasa->status)->toBe('active')
        ->and($madrasa->is_trial)->toBeTrue()
        ->and($madrasa->access_ends_on->toDateString())->toBe('2027-01-22')
        ->and($madrasa->users()->wherePivot('role', 'owner')->sole()->id)->toBe($applicant->id)
        ->and($applicant->fresh()->registration_status)->toBe('approved')
        ->and(DB::table('admission_departments')->where('tenant_id', $madrasa->id)->exists())->toBeTrue()
        ->and(PlatformAuditLog::query()->where('tenant_id', $madrasa->id)->pluck('action')->all())->toBe(['applied', 'approved']);
    Notification::assertSentTo($applicant, MadrasaStatusNotification::class);

    $applicant->markEmailAsVerified();
    $this->actingAs($applicant->fresh())->get(route('admin.dashboard'))->assertOk();
    // A second approval must not restart the trial.
    $this->actingAs($this->platform)->patch(route('platform.madrasas.status', $madrasa), ['action' => 'approve'])->assertSessionHasErrors('action');
});

test('a turned down application stays closed and shows its reason only to the applicant', function () {
    $applicant = User::factory()->create();
    $this->actingAs($applicant)->post(route('tenants.store'), ['name' => 'Second Madrasa'])->assertRedirect(route('dashboard'));
    $this->post(route('tenants.store'), ['name' => 'Third Madrasa'])->assertSessionHasErrors('name');
    $madrasa = Tenant::query()->where('name', 'Second Madrasa')->sole();

    $this->actingAs($this->platform)->patch(route('platform.madrasas.status', $madrasa), ['action' => 'reject'])->assertSessionHasErrors('reason');
    $this->patch(route('platform.madrasas.status', $madrasa), ['action' => 'reject', 'reason' => 'Details missing'])->assertSessionHasNoErrors();

    $this->actingAs($applicant)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->component('dashboard')->where('applications.0.status', 'rejected')->where('applications.0.reason', 'Details missing')->has('applications', 1));
    $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->has('applications', 0));
    expect($applicant->fresh()->registration_status)->not->toBe('rejected');
});

test('a filled hidden field creates nothing', function () {
    applyForMadrasa(['website' => 'http://spam.test'])->assertRedirect(route('registration.success'));

    expect(User::query()->where('email', 'founder@example.com')->exists())->toBeFalse()
        ->and(Tenant::query()->count())->toBe(1);
});

test('suspending a madrasa keeps its people out and leaves their other madrasa open', function () {
    $other = Tenant::create(['name' => 'Another Madrasa']);
    $teacher = User::factory()->create();
    $this->madrasa->users()->attach($teacher->id, ['role' => Tenant::ROLE_STAFF]);
    $other->users()->attach($teacher->id, ['role' => Tenant::ROLE_STAFF]);

    $this->actingAs($this->platform)->patch(route('platform.madrasas.status', $this->madrasa), ['action' => 'suspend', 'reason' => 'Unpaid'])->assertSessionHasNoErrors();

    $this->actingAs($this->owner)->get(route('admin.dashboard'))->assertRedirect(route('madrasa.closed'));
    $this->get(route('madrasa.closed'))->assertInertia(fn (Assert $page) => $page->component('auth/madrasa-closed')->where('reason', 'Unpaid'));
    $this->postJson(route('admin.classes.store'), ['name' => 'X'])->assertStatus(423);
    $this->from('/admin/classes')->post(route('admin.classes.store'), ['name' => 'X'])->assertSessionHasErrors('madrasa');
    $this->get(route('profile.edit'))->assertOk();
    $this->get('/software')->assertRedirect();

    // The teacher lands in the open madrasa, and does not learn why the other one is closed.
    $this->flushSession();
    $this->actingAs($teacher)->get(route('dashboard'))->assertRedirect(route('staff.dashboard'));
    $this->withSession(['current_tenant_id' => $this->madrasa->id])->get(route('staff.dashboard'))->assertRedirect(route('madrasa.closed'));
    $this->get(route('madrasa.closed'))->assertInertia(fn (Assert $page) => $page->where('reason', null)->where('contact', null)->where('others.0.id', $other->id));

    $this->actingAs($this->platform)->patch(route('platform.madrasas.status', $this->madrasa), ['action' => 'reactivate'])->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->get(route('admin.dashboard'))->assertOk();
});

test('an ended plan gives grace days, then allows reading only', function () {
    setSubscription($this->madrasa, ['access_ends_on' => '2026-12-31']);
    $this->actingAs($this->owner);

    $this->travelTo('2026-12-31 08:00:00');
    expect($this->madrasa->accessState())->toBe('active');
    $this->travelTo('2027-01-07 08:00:00');
    expect($this->madrasa->accessState())->toBe('grace');
    $this->post(route('admin.branches.store'), ['name' => 'Grace Branch', 'is_active' => true])->assertSessionHasNoErrors();
    $this->get(route('admin.branches.index'))->assertInertia(fn (Assert $page) => $page
        ->where('tenancy.current.access.state', 'grace')->where('tenancy.current.access.read_only_from', '2027-01-08'));

    $this->travelTo('2027-01-08 08:00:00');
    expect($this->madrasa->accessState())->toBe('read_only');
    $this->get(route('admin.branches.index'))->assertOk();
    $this->post(route('admin.branches.store'), ['name' => 'Late Branch', 'is_active' => true])->assertSessionHasErrors('madrasa');
    $this->postJson(route('admin.branches.store'), ['name' => 'Late Branch', 'is_active' => true])->assertStatus(423);
    expect(DB::table('branches')->pluck('name')->all())->toBe(['Grace Branch']);
    $this->put(route('user-password.update'), [])->assertSessionDoesntHaveErrors('madrasa');

    $this->actingAs($this->platform)->put(route('platform.madrasas.subscription', $this->madrasa), ['access_ends_on' => '2028-01-08'])->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->post(route('admin.branches.store'), ['name' => 'Late Branch', 'is_active' => true])->assertSessionHasNoErrors();
    expect(DB::table('branches')->count())->toBe(2);
});

test('only people who can act are warned before the end', function () {
    setSubscription($this->madrasa, ['access_ends_on' => '2026-12-28', 'is_trial' => true]);
    $teacher = User::factory()->create();
    $this->madrasa->users()->attach($teacher->id, ['role' => Tenant::ROLE_STAFF]);

    $this->actingAs($this->owner)->get(route('admin.dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('tenancy.current.access.days_left', 5)->where('tenancy.current.access.trial', true));
    $this->actingAs($teacher)->get(route('staff.dashboard'))->assertInertia(fn (Assert $page) => $page->where('tenancy.current.access', null));
});

test('an owner cannot change members of a closed madrasa by its address', function () {
    $open = Tenant::create(['name' => 'Open Madrasa']);
    $open->users()->attach($this->owner->id, ['role' => Tenant::ROLE_OWNER]);
    $member = User::factory()->create();
    $this->madrasa->users()->attach($member->id, ['role' => Tenant::ROLE_STAFF]);
    setSubscription($this->madrasa, ['access_ends_on' => '2026-01-01']);

    $this->actingAs($this->owner)->withSession(['current_tenant_id' => $open->id])
        ->patch(route('tenants.members.update', [$this->madrasa, $member]), ['role' => Tenant::ROLE_ADMIN])->assertForbidden();
    expect($this->madrasa->users()->whereKey($member->id)->sole()->pivot->role)->toBe(Tenant::ROLE_STAFF);
});

test('the student limit stops every way of making a student active and never touches the rest', function () {
    addActiveStudents($this->madrasa, 2);
    $plan = Plan::query()->create(['name' => 'Small', 'student_limit' => 2, 'is_active' => true]);
    setSubscription($this->madrasa, ['plan_id' => $plan->id]);

    expect(fn () => addActiveStudents($this->madrasa, 1))->toThrow(ValidationException::class);

    PublicTenant::run($this->madrasa, function (): void {
        $waiting = Student::create(['name' => 'Waiting', 'status' => 'pending_admission']);
        expect(fn () => $waiting->update(['status' => 'active']))->toThrow(ValidationException::class);
        // Changing something else about an active student still works.
        $active = Student::query()->where('status', 'active')->first();
        $active->update(['phone' => '0300']);
        $active->delete();
        Student::query()->where('status', 'pending_admission')->sole()->update(['status' => 'active']);
        expect(fn () => $active->restore())->toThrow(ValidationException::class);
    });

    // One madrasa's limit says nothing about another's.
    addActiveStudents(Tenant::create(['name' => 'Free Madrasa']), 3);
    setSubscription($this->madrasa, ['student_limit_override' => 3]);
    addActiveStudents($this->madrasa, 1);
    expect(DB::table('students')->where('tenant_id', $this->madrasa->id)->whereNull('deleted_at')->where('status', 'active')->count())->toBe(3);
});

test('the trial student limit applies only during a trial', function () {
    app(SubscriptionSettings::class)->save(['trial_days' => 30, 'grace_days' => 7, 'trial_student_limit' => 1], $this->platform);
    setSubscription($this->madrasa, ['is_trial' => true]);
    addActiveStudents($this->madrasa, 1);
    expect(fn () => addActiveStudents($this->madrasa, 1))->toThrow(ValidationException::class);

    $plan = Plan::query()->create(['name' => 'Open', 'is_active' => true]);
    $this->actingAs($this->platform)->put(route('platform.madrasas.subscription', $this->madrasa), ['plan_id' => $plan->id])->assertSessionHasNoErrors();
    expect($this->madrasa->refresh()->is_trial)->toBeFalse()->and($this->madrasa->studentLimit())->toBeNull();
    addActiveStudents($this->madrasa->unsetRelations(), 1);
});

test('platform pages are for the platform owner only and show counts, not records', function () {
    addActiveStudents($this->madrasa, 1);
    $pages = [route('platform.home'), route('platform.madrasas.index'), route('platform.madrasas.show', $this->madrasa), route('platform.plans.index')];

    foreach ($pages as $page) {
        $this->actingAs($this->owner)->get($page)->assertForbidden();
        $this->actingAs($this->platform)->get($page)->assertOk()->assertDontSee(DB::table('students')->value('name'));
    }
    $this->actingAs($this->owner);
    $this->patch(route('platform.madrasas.status', $this->madrasa), ['action' => 'suspend', 'reason' => 'x'])->assertForbidden();
    $this->put(route('platform.madrasas.subscription', $this->madrasa), ['access_ends_on' => '2099-01-01'])->assertForbidden();
    $this->post(route('platform.plans.store'), ['name' => 'Mine', 'is_active' => true])->assertForbidden();
    $this->put(route('platform.plans.settings'), ['trial_days' => 365, 'grace_days' => 90])->assertForbidden();
    expect(Plan::query()->exists())->toBeFalse()->and($this->madrasa->fresh()->access_ends_on)->toBeNull();

    $this->actingAs($this->platform)->get(route('dashboard'))->assertRedirect(route('platform.home'));
});

test('madrasas can be searched and filtered', function () {
    Tenant::create(['name' => 'South 100% Madrasa'])->forceFill(['status' => 'suspended'])->save();
    $this->actingAs($this->platform);

    $this->get(route('platform.madrasas.index', ['search' => 'North']))->assertInertia(fn (Assert $page) => $page->has('madrasas.data', 1)->where('madrasas.data.0.name', 'North Madrasa'));
    $this->get(route('platform.madrasas.index', ['status' => 'suspended']))->assertInertia(fn (Assert $page) => $page->has('madrasas.data', 1));
});

test('plans are created, changed, and deleted only when unused', function () {
    $this->actingAs($this->platform);
    $this->post(route('platform.plans.store'), ['name' => 'Basic', 'student_limit' => 100, 'monthly_price' => '2500', 'is_active' => true])->assertSessionHasNoErrors();
    $this->post(route('platform.plans.store'), ['name' => 'Basic', 'is_active' => true])->assertSessionHasErrors('name');
    $plan = Plan::query()->sole();
    $this->put(route('platform.madrasas.subscription', $this->madrasa), ['plan_id' => $plan->id, 'access_ends_on' => '2027-12-31', 'note' => 'Receipt 12'])->assertSessionHasNoErrors();

    $this->delete(route('platform.plans.destroy', $plan))->assertSessionHasErrors('plan');
    $this->patch(route('platform.plans.update', $plan), ['name' => 'Basic', 'student_limit' => 150, 'is_active' => false])->assertSessionHasNoErrors();
    // An inactive plan stays with those who have it, and cannot be given to others.
    $this->put(route('platform.madrasas.subscription', $this->madrasa), ['plan_id' => $plan->id, 'access_ends_on' => '2028-12-31'])->assertSessionHasNoErrors();
    $this->put(route('platform.madrasas.subscription', Tenant::create(['name' => 'New'])), ['plan_id' => $plan->id])->assertSessionHasErrors('plan_id');

    $log = PlatformAuditLog::query()->where('action', 'subscription_changed')->first();
    expect($log->note)->toBe('Receipt 12')->and($log->changes['plan'])->toBe([null, 'Basic'])
        ->and(PlatformAuditLog::query()->where('action', 'plan_changed')->sole()->changes['student_limit'])->toBe([100, 150]);

    $this->put(route('platform.madrasas.subscription', $this->madrasa), ['access_ends_on' => null])->assertSessionHasNoErrors();
    $this->delete(route('platform.plans.destroy', $plan))->assertSessionHasNoErrors();
    expect(Plan::query()->exists())->toBeFalse();
});

test('access to one madrasa is stopped without touching the other', function () {
    $other = Tenant::create(['name' => 'Another Madrasa']);
    $teacher = User::factory()->create();
    $this->madrasa->users()->attach($teacher->id, ['role' => Tenant::ROLE_STAFF]);
    $other->users()->attach($teacher->id, ['role' => Tenant::ROLE_STAFF]);
    $url = route('admin.users.access', $teacher);

    $this->actingAs($this->owner)->patch($url, ['action' => 'stop'])->assertSessionHasErrors('reason');
    $this->patch($url, ['action' => 'stop', 'reason' => 'Left the madrasa'])->assertSessionHasNoErrors();
    expect($teacher->fresh()->is_active)->toBeTrue();

    $this->actingAs($teacher)->withSession(['current_tenant_id' => $this->madrasa->id])->get(route('staff.dashboard'))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('tenancy.current.id', $other->id)->has('tenancy.tenants', 1));
    $this->post(route('tenants.switch', $this->madrasa))->assertNotFound();

    // The other madrasa's owner cannot read the reason or change it.
    $otherOwner = User::factory()->create();
    $other->users()->attach($otherOwner->id, ['role' => Tenant::ROLE_OWNER]);
    $teacher->forceFill(['registration_tenant_id' => $other->id, 'registration_status' => 'approved', 'registration_role' => 'staff'])->save();
    $this->actingAs($otherOwner)->withSession(['current_tenant_id' => $other->id])->get(route('admin.user-approvals.show', $teacher))
        ->assertOk()->assertDontSee('Left the madrasa');

    $this->actingAs($this->owner)->patch($url, ['action' => 'restore'])->assertSessionHasNoErrors();
    $this->actingAs($teacher)->post(route('tenants.switch', $this->madrasa))->assertRedirect(route('dashboard'));
});

test('access cannot be stopped by the wrong person or for a protected account', function () {
    $admin = User::factory()->create();
    $secondAdmin = User::factory()->create();
    $teacher = User::factory()->create();
    $this->madrasa->users()->attach($admin->id, ['role' => Tenant::ROLE_ADMIN]);
    $this->madrasa->users()->attach($secondAdmin->id, ['role' => Tenant::ROLE_ADMIN]);
    $this->madrasa->users()->attach($teacher->id, ['role' => Tenant::ROLE_STAFF]);
    $stop = ['action' => 'stop', 'reason' => 'x'];

    $this->actingAs($admin)->patch(route('admin.users.access', $this->owner), $stop)->assertForbidden();
    $this->patch(route('admin.users.access', $secondAdmin), $stop)->assertForbidden();
    $this->patch(route('admin.users.access', $admin), $stop)->assertForbidden();
    $this->patch(route('admin.users.access', User::factory()->create()), $stop)->assertNotFound();
    $this->actingAs($teacher)->patch(route('admin.users.access', $admin), $stop)->assertForbidden();
    expect(DB::table('tenant_user')->whereNotNull('suspended_at')->exists())->toBeFalse();
});

test('only the command line makes an account a platform owner', function () {
    $this->actingAs($this->owner)->get('/platform')->assertForbidden();

    $this->artisan('platform:owner', ['email' => 'nobody@example.test'])->assertFailed();
    $this->artisan('platform:owner', ['email' => mb_strtoupper($this->owner->email)])->assertSuccessful();
    $this->actingAs($this->owner->fresh())->get('/platform')->assertOk();

    $this->artisan('platform:owner', ['email' => $this->owner->email, '--remove' => true])->assertSuccessful();
    $this->actingAs($this->owner->fresh())->get('/platform')->assertForbidden();
    expect(PlatformAuditLog::query()->pluck('action')->all())->toBe(['owner_added', 'owner_removed']);
});

test('the overview shows registrations, size, limits and plans as counts', function () {
    $plan = Plan::query()->create(['name' => 'Small', 'student_limit' => 10, 'is_active' => true]);
    setSubscription($this->madrasa, ['plan_id' => $plan->id, 'created_at' => now()->subMonths(2)]);
    addActiveStudents($this->madrasa, 9);
    owned($this->madrasa, Branch::class, ['name' => 'Main', 'is_active' => true]);
    $trial = Tenant::create(['name' => 'Trial Madrasa']);
    setSubscription($trial, ['is_trial' => true, 'created_at' => now()->subMonths(2)]);
    addActiveStudents($trial, 3);
    $old = Tenant::create(['name' => 'Old Madrasa']);
    setSubscription($old, ['created_at' => now()->subYears(2)]);
    // Suspended: not among the active ones, but its registration counts.
    $closed = Tenant::create(['name' => 'Closed Madrasa']);
    setSubscription($closed, ['student_limit_override' => 1]);
    addActiveStudents($closed, 1);
    setSubscription($closed, ['status' => Tenant::STATUS_SUSPENDED]);

    $this->actingAs($this->platform)->get(route('platform.home'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('counts.branches', 1)
        ->has('joined', 12)
        ->where('joined.0', ['month' => '2026-01', 'total' => 0])
        ->where('joined.9', ['month' => '2026-10', 'total' => 2])
        ->where('joined.11', ['month' => '2026-12', 'total' => 1])
        ->where('largest', [
            ['id' => $this->madrasa->id, 'name' => 'North Madrasa', 'students' => 9, 'limit' => 10],
            ['id' => $trial->id, 'name' => 'Trial Madrasa', 'students' => 3, 'limit' => null],
        ])
        ->has('nearLimit', 1)
        ->where('nearLimit.0.id', $this->madrasa->id)
        ->has('plans', 3)
        ->where('plans', fn ($plans) => collect($plans)->map(fn ($row) => [$row['plan'], $row['trial'], $row['madrasas']])->sort()->values()->all()
            === collect([['Small', false, 1], [null, true, 1], [null, false, 1]])->sort()->values()->all()));

    $this->get(route('platform.madrasas.index', ['search' => 'North']))->assertInertia(fn (Assert $page) => $page->where('madrasas.data.0.branches', 1));
});

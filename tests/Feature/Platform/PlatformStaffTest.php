<?php

use App\Enums\PlatformRole;
use App\Models\DemoRequest;
use App\Models\Plan;
use App\Models\PlanPayment;
use App\Models\PlatformAuditLog;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\MadrasaStatusNotification;
use App\Notifications\PlanMoneyNotification;
use App\Services\MadrasaSubscriptions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Notification::fake();
    $this->travelTo(now()->setDate(2026, 12, 25)->setTime(8, 0));
    $this->boss = platformPerson('owner');
    $this->plan = Plan::create(['name' => 'Basic', 'monthly_price' => 7431, 'yearly_price' => 70000, 'is_active' => true]);
    $this->madrasa = Tenant::create(['name' => 'North Madrasa']);
    $this->madrasa->forceFill(['plan_id' => $this->plan->id, 'access_ends_on' => '2026-12-31'])->save();
    app(MadrasaSubscriptions::class)->begin($this->madrasa, $this->boss);
    $this->actingAs($this->boss);
});

/** Someone of the platform, who can already open it. */
function platformPerson(string $role, bool $twoFactor = true): User
{
    $person = User::factory()->create(['name' => ucfirst($role).' Person']);
    $person->forceFill([
        ...($role === 'owner' ? ['is_platform_admin' => true] : ['platform_role' => $role]),
        ...($twoFactor ? ['two_factor_secret' => encrypt('SECRETSECRET2345'), 'two_factor_recovery_codes' => encrypt('[]'), 'two_factor_confirmed_at' => now()] : []),
    ])->save();

    return $person;
}

/** @param array<string, mixed> $changes */
function newPerson(array $changes = []): array
{
    return ['name' => 'Maryam', 'email' => 'maryam@example.com', 'role' => 'billing', 'password' => 'password', ...$changes];
}

test('the owner adds a person, who gets a link to choose a password', function () {
    $this->post(route('platform.staff.store'), newPerson(['email' => ' Maryam@Example.com ']))->assertSessionHasNoErrors()
        ->assertSessionHas('inertia.flash_data.admissionAccountSetupSent');
    $person = User::query()->where('email', 'maryam@example.com')->sole();

    expect($person->platformRole())->toBe(PlatformRole::Billing)
        ->and($person->isPlatformAdmin())->toBeFalse()
        ->and($person->must_change_password)->toBeTrue()
        ->and($person->tenants()->exists())->toBeFalse();
    $entry = PlatformAuditLog::query()->where('action', 'staff_added')->sole();
    expect($entry->actor_id)->toBe($this->boss->id)->and($entry->note)->toBe('maryam@example.com')
        ->and($entry->changes)->toBe(['platform_role' => [null, 'billing']]);

    $this->get(route('platform.staff.index'))->assertInertia(fn (Assert $page) => $page->component('platform/staff')
        ->has('people', 2)->where('people.1.waiting', true)->where('people.1.twoFactor', false)->where('ready', true));
});

test('someone who already has an account keeps the password and the madrasa', function () {
    $teacher = User::factory()->create(['email' => 'maryam@example.com', 'password' => Hash::make('their own')]);
    $this->madrasa->users()->attach($teacher->id, ['role' => Tenant::ROLE_STAFF]);

    $this->post(route('platform.staff.store'), newPerson())->assertSessionHasNoErrors()->assertSessionMissing('inertia.flash_data.admissionAccountSetupSent');
    expect(Hash::check('their own', $teacher->fresh()->password))->toBeTrue()
        ->and($teacher->fresh()->platformRole())->toBe(PlatformRole::Billing);

    $this->delete(route('platform.staff.destroy', $teacher), ['password' => 'password'])->assertSessionHasNoErrors();
    expect($teacher->fresh()->platformRole())->toBeNull()->and($teacher->fresh()->tenants()->count())->toBe(1);
});

test('an account that should not get in is refused', function (array $state, ?string $membership) {
    $person = User::factory()->create(['email' => 'maryam@example.com']);
    $person->forceFill($state)->save();
    if ($membership !== null) {
        $this->madrasa->users()->attach($person->id, ['role' => $membership]);
    }

    $this->post(route('platform.staff.store'), newPerson())->assertSessionHasErrors('email');
    expect($person->fresh()->platform_role)->toBe($state['platform_role'] ?? null);
})->with([
    'an owner' => [['is_platform_admin' => true], null],
    'already there' => [['platform_role' => 'support'], null],
    'a parent login' => [['is_parent_account' => true], null],
    'a student' => [[], Tenant::ROLE_STUDENT],
    'a blocked account' => [['is_active' => false], null],
    'a waiting registration' => [['registration_status' => 'pending'], null],
]);

test('every change asks for the password and for the owner’s own second step', function () {
    $person = platformPerson('support');
    $steps = fn (string $password) => [
        $this->post(route('platform.staff.store'), newPerson(['password' => $password])),
        $this->patch(route('platform.staff.update', $person), ['role' => 'billing', 'password' => $password]),
        $this->delete(route('platform.staff.destroy', $person), ['password' => $password]),
        $this->delete(route('platform.staff.two-factor', $person), ['password' => $password]),
        $this->post(route('platform.staff.link', $person), ['password' => $password]),
    ];
    foreach ($steps('wrong') as $response) {
        $response->assertSessionHasErrors('password');
    }
    $this->boss->forceFill(['two_factor_confirmed_at' => null])->save();
    foreach ($steps('password') as $response) {
        $response->assertSessionHasErrors('password');
    }

    expect($person->fresh()->platformRole())->toBe(PlatformRole::Support)
        ->and($person->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue()
        ->and(User::query()->where('email', 'maryam@example.com')->exists())->toBeFalse()
        ->and(PlatformAuditLog::query()->whereIn('action', PlatformAuditLog::GROUPS['people'])->exists())->toBeFalse();
});

test('a role is changed or taken away at once, and both are logged', function () {
    $person = platformPerson('support');
    $this->patch(route('platform.staff.update', $person), ['role' => 'owner', 'password' => 'password'])->assertSessionHasErrors('role');
    $this->patch(route('platform.staff.update', $person), ['role' => 'billing', 'password' => 'password'])->assertSessionHasNoErrors();
    expect(PlatformAuditLog::query()->where('action', 'staff_role_changed')->sole()->changes)->toBe(['platform_role' => ['support', 'billing']]);
    $this->actingAs($person->fresh())->get(route('platform.reports.index'))->assertOk();

    $this->actingAs($this->boss)->delete(route('platform.staff.destroy', $person), ['password' => 'password'])->assertSessionHasNoErrors();
    $this->actingAs($person->fresh())->get(route('platform.home'))->assertForbidden();
    expect(PlatformAuditLog::query()->where('action', 'staff_removed')->sole()->note)->toBe($person->email);
});

test('an owner cannot be changed here, and the column alone makes nobody an owner', function () {
    $other = platformPerson('owner');
    $this->patch(route('platform.staff.update', $other), ['role' => 'support', 'password' => 'password'])->assertSessionHasErrors('person');
    $this->delete(route('platform.staff.destroy', $other), ['password' => 'password'])->assertSessionHasErrors('person');
    $this->delete(route('platform.staff.two-factor', $other), ['password' => 'password'])->assertForbidden();
    expect($other->fresh()->isPlatformAdmin())->toBeTrue();

    foreach (['owner', 'admin', ''] as $value) {
        $person = platformPerson('support');
        $person->forceFill(['platform_role' => $value])->save();
        expect($person->platformRole())->toBeNull();
        $this->actingAs($person)->get(route('platform.home'))->assertForbidden();
    }
});

test('staff open nothing before their second step is on, and the owner is only reminded', function () {
    $person = platformPerson('billing', twoFactor: false);
    $this->actingAs($person)->get(route('platform.home'))->assertRedirect(route('two-factor.show'));
    $this->post(route('platform.madrasas.payments.store', $this->madrasa), [])->assertForbidden();

    $this->boss->forceFill(['two_factor_confirmed_at' => null])->save();
    $this->actingAs($this->boss)->get(route('platform.home'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('needsTwoFactor', true));
});

test('a link is made again only for staff who have not chosen a password', function () {
    $person = platformPerson('support');
    $this->post(route('platform.staff.link', $person), ['password' => 'password'])->assertForbidden();
    $person->forceFill(['must_change_password' => true])->save();
    $this->post(route('platform.staff.link', $person), ['password' => 'password'])->assertSessionHas('inertia.flash_data.admissionAccountSetupSent');

    // The login belongs to a madrasa too, whose office gives out its links.
    $this->madrasa->users()->attach($person->id, ['role' => Tenant::ROLE_STAFF]);
    $this->post(route('platform.staff.link', $person), ['password' => 'password'])->assertForbidden();
    expect(PlatformAuditLog::query()->where('action', 'staff_link_made')->count())->toBe(1);
});

test('the owner resets the second step of someone who lost the phone', function () {
    $person = platformPerson('support');
    $this->delete(route('platform.staff.two-factor', $person), ['password' => 'password'])->assertSessionHasNoErrors();

    expect($person->fresh()->two_factor_secret)->toBeNull()
        ->and(PlatformAuditLog::query()->where('action', 'two_factor_off')->sole()->actor_id)->toBe($this->boss->id);
    $this->actingAs($person->fresh())->get(route('platform.home'))->assertRedirect(route('two-factor.show'));
});

test('each role opens exactly these routes of the platform', function () {
    $everyone = ['platform.home', 'platform.madrasas.index', 'platform.madrasas.show'];
    $expected = [
        'billing' => [
            ...$everyone, 'platform.invoices.cancel', 'platform.invoices.index', 'platform.invoices.print', 'platform.madrasas.invoices.store',
            'platform.madrasas.payments.store', 'platform.madrasas.subscription', 'platform.madrasas.subscription.cancel',
            'platform.madrasas.subscription.renew', 'platform.madrasas.subscription.resume', 'platform.payments.cancel', 'platform.payments.index',
            'platform.payments.proof', 'platform.payments.refund', 'platform.payments.refuse', 'platform.payments.verify', 'platform.refunds.cancel',
            'platform.reports.export', 'platform.reports.index',
        ],
        'support' => [...$everyone, 'platform.demo-requests.index', 'platform.demo-requests.update', 'platform.madrasas.edit', 'platform.madrasas.update'],
    ];
    $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($route) => Str::startsWith($route->uri(), 'platform'));

    // Without a name a route would be closed to staff, and nobody would see why.
    expect($routes->filter(fn ($route) => ! Str::startsWith((string) $route->getName(), 'platform.')))->toBeEmpty();
    foreach ($expected as $role => $names) {
        $open = $routes->map->getName()->unique()->filter(fn (string $name) => PlatformRole::from($role)->mayOpen($name))->sort()->values()->all();
        expect($open)->toBe(collect($names)->sort()->values()->all());
    }
    expect(PlatformRole::Billing->mayOpen(null))->toBeFalse()->and(PlatformRole::Support->mayOpen('platform.something-new'))->toBeFalse();
});

test('billing takes payments and reads reports, and cannot decide about madrasas', function () {
    $this->actingAs(platformPerson('billing'));
    $this->post(route('platform.madrasas.payments.store', $this->madrasa), [
        'amount' => 7431, 'paid_on' => '2026-12-25', 'method' => 'bank', 'access_ends_on' => '2027-01-31', 'request_key' => (string) Str::uuid(),
    ])->assertSessionHasNoErrors();
    expect(PlanPayment::query()->sole()->recorded_by_name)->toBe('Billing Person');

    $this->get(route('platform.home'))->assertInertia(fn (Assert $page) => $page->where('money.received', 7431)->where('recent', null)->missing('counts.requests'));
    $this->get(route('platform.madrasas.show', $this->madrasa))->assertInertia(fn (Assert $page) => $page->where('paid', 7431)->where('history', null));

    $this->patch(route('platform.madrasas.status', $this->madrasa), ['action' => 'suspend', 'reason' => 'Not allowed'])->assertForbidden();
    $this->delete(route('platform.madrasas.destroy', $this->madrasa), ['name' => 'North Madrasa', 'reason' => 'Not allowed'])->assertForbidden();
    $this->get(route('platform.madrasas.edit', $this->madrasa))->assertForbidden();
    $this->get(route('platform.plans.index'))->assertForbidden();
    $this->get(route('platform.accounts.index'))->assertForbidden();
    $this->post(route('platform.staff.store'), newPerson())->assertForbidden();
    $this->get(route('platform.activity'))->assertForbidden();
    expect($this->madrasa->fresh()->status)->toBe(Tenant::STATUS_ACTIVE);
});

test('support corrects a madrasa and never sees a price', function () {
    $this->post(route('platform.madrasas.payments.store', $this->madrasa), [
        'amount' => 7431, 'paid_on' => '2026-12-25', 'method' => 'bank', 'request_key' => (string) Str::uuid(),
    ])->assertSessionHasNoErrors();
    $request = DemoRequest::query()->create([
        'type' => 'demo', 'madrasa_name' => 'South', 'contact_name' => 'Bilal', 'email' => 'bilal@example.com', 'phone' => '03001234567', 'city' => 'Karak',
    ]);
    $this->actingAs(platformPerson('support'));

    foreach ([route('platform.home'), route('platform.madrasas.index'), route('platform.madrasas.show', $this->madrasa)] as $page) {
        expect($this->get($page)->assertOk()->getContent())->not->toContain('7431');
    }
    $this->get(route('platform.home'))->assertInertia(fn (Assert $page) => $page->where('money', null)->where('payments', 0)->where('counts.requests', 1));
    $this->get(route('platform.madrasas.show', $this->madrasa))->assertInertia(fn (Assert $page) => $page
        ->missing('payments')->missing('invoices')->missing('paid')->missing('owed')->where('plans', [])->where('history', null)
        ->where('subscription.price', null)->where('subscription.periods.0.price', null)->where('madrasa.plan', 'Basic'));

    $this->patch(route('platform.demo-requests.update', $request), ['status' => 'resolved'])->assertSessionHasNoErrors();
    $this->get(route('platform.madrasas.edit', $this->madrasa))->assertOk();
    $this->patch(route('platform.madrasas.update', $this->madrasa), ['name' => 'North Madrasa School', 'slug' => $this->madrasa->slug])->assertSessionHasNoErrors()->assertRedirect();
    expect($this->madrasa->fresh()->name)->toBe('North Madrasa School')
        ->and(PlatformAuditLog::query()->where('action', 'details_changed')->sole()->actor->name)->toBe('Support Person');

    $this->post(route('platform.madrasas.subscription.renew', $this->madrasa), ['ends_on' => '2099-01-01'])->assertForbidden();
    $this->get(route('platform.payments.index'))->assertForbidden();
    $this->get(route('platform.reports.index'))->assertForbidden();
    $this->get(route('platform.reports.export'))->assertForbidden();
    $this->patch(route('platform.madrasas.status', $this->madrasa), ['action' => 'suspend', 'reason' => 'Not allowed'])->assertForbidden();
});

test('the menu of each role leads only to pages it may open', function (string $role, array $can, array $pages) {
    $person = platformPerson($role);
    $response = $this->actingAs($person)->get(route('platform.home'))->assertOk();
    $given = array_filter($response->viewData('page')['props']['auth']['can'], fn (bool $right, string $key) => $right && Str::startsWith($key, 'platform.'), ARRAY_FILTER_USE_BOTH);
    expect(array_keys($given))->toBe($can);

    // The same links are checked against the menu in navigation.test.ts.
    foreach ($pages as $page) {
        $this->get($page)->assertOk();
    }
    $this->get('/dashboard')->assertRedirect(route('platform.home'));
})->with([
    'owner' => ['owner', ['platform.view', 'platform.manage', 'platform.money', 'platform.help'], [
        '/platform', '/platform/madrasas', '/platform/plans', '/platform/invoices', '/platform/payments', '/platform/reports',
        '/platform/demo-requests', '/platform/site', '/platform/staff', '/platform/activity', '/platform/server', '/settings/profile',
    ]],
    'billing' => ['billing', ['platform.view', 'platform.money'], ['/platform', '/platform/madrasas', '/platform/invoices', '/platform/payments', '/platform/reports', '/settings/profile']],
    'support' => ['support', ['platform.view', 'platform.help'], ['/platform', '/platform/madrasas', '/platform/demo-requests', '/settings/profile']],
]);

test('nobody of a madrasa opens the staff, activity or report pages', function (?string $role) {
    $person = User::factory()->create();
    if ($role !== null) {
        $this->madrasa->users()->attach($person->id, ['role' => $role]);
    }
    $this->actingAs($person);

    foreach (['staff.index', 'activity', 'reports.index', 'reports.export'] as $name) {
        $this->get(route("platform.{$name}"))->assertForbidden();
    }
    $this->post(route('platform.staff.store'), newPerson(['email' => $person->email]))->assertForbidden();
    $this->patch(route('platform.staff.update', $person), ['role' => 'billing', 'password' => 'password'])->assertForbidden();
    expect($person->fresh()->platform_role)->toBeNull();

    auth()->logout();
    $this->get(route('platform.staff.index'))->assertRedirect(route('login'));
})->with([Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN, Tenant::ROLE_STAFF, Tenant::ROLE_PARENT, null]);

test('the admin of a madrasa cannot take over the account of platform staff', function () {
    $person = platformPerson('support');
    $this->madrasa->users()->attach($person->id, ['role' => Tenant::ROLE_STAFF]);
    $owner = User::factory()->create();
    $this->madrasa->users()->attach($owner->id, ['role' => Tenant::ROLE_OWNER]);
    $this->actingAs($owner)->withSession(['current_tenant_id' => $this->madrasa->id]);
    $rename = fn () => $this->patch(route('admin.users.update', $person), ['name' => 'Taken', 'email' => $person->email]);

    $rename()->assertForbidden();
    $this->delete(route('admin.users.destroy', $person))->assertForbidden();
    expect($person->fresh()->name)->toBe('Support Person')->and($person->tenants()->exists())->toBeTrue();

    // Once the person has left the platform, the madrasa manages the login as before.
    $person->forceFill(['platform_role' => null])->save();
    $rename()->assertSessionHasNoErrors();
    expect($person->fresh()->name)->toBe('Taken');
});

test('emails go to the people whose work it is', function () {
    [$billing, $support] = [platformPerson('billing'), platformPerson('support')];
    $away = platformPerson('billing');
    $away->forceFill(['is_active' => false])->save();
    $owner = User::factory()->create();
    $this->madrasa->users()->attach($owner->id, ['role' => Tenant::ROLE_OWNER]);

    $this->actingAs($owner)->withSession(['current_tenant_id' => $this->madrasa->id])->post(route('admin.plan.pay'), [
        'amount' => 7431, 'paid_on' => '2026-12-25', 'method' => 'bank', 'reference' => 'TX-1', 'request_key' => (string) Str::uuid(),
    ])->assertSessionHasNoErrors();
    Notification::assertSentTo([$this->boss, $billing], PlanMoneyNotification::class);
    Notification::assertNotSentTo([$support, $away], PlanMoneyNotification::class);
    Notification::assertNotSentTo([$billing, $support], MadrasaStatusNotification::class);
});

test('staff who delete their own account leave a line in the log', function () {
    $person = platformPerson('support');
    $this->actingAs($person)->delete(route('profile.destroy'), ['password' => 'password'])->assertSessionHasNoErrors();

    expect(User::query()->whereKey($person->id)->exists())->toBeFalse()
        ->and(PlatformAuditLog::query()->where('action', 'staff_removed')->sole()->note)->toContain("Account {$person->id}");
});

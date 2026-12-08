<?php

use App\Models\Notice;
use App\Models\Tenant;
use App\Models\User;
use App\Support\NavigationPermissions;
use App\Tenancy\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Covers the audit fixes: capability-driven navigation, staff search scoping,
 * notification tenant isolation (no fabricated rows) and the locale cookie.
 */
function tenantWith(string $role, ?User $user = null): array
{
    $user ??= User::factory()->create();
    $tenant = Tenant::create(['name' => 'Scope Tenant '.Str::random(6)]);
    $tenant->users()->attach($user->id, ['role' => $role]);

    // Load through the relation so the pivot role is present, as in SetTenantContext.
    $tenants = $user->tenants()->get();
    app(TenantContext::class)->initialize($tenants, $tenants->firstWhere('id', $tenant->id));

    return [$user, $tenant];
}

test('navigation capabilities follow the tenant role', function () {
    [$owner] = tenantWith(Tenant::ROLE_OWNER);
    $can = app(NavigationPermissions::class)->for($owner);

    expect($can['admin.dashboard'])->toBeTrue()
        ->and($can['admission.manage'])->toBeTrue()
        ->and($can['fees.view'])->toBeTrue()
        ->and($can['users.manage'])->toBeTrue()
        ->and($can['search.use'])->toBeTrue()
        ->and($can['student.portal'])->toBeFalse();

    [$accountant] = tenantWith(Tenant::ROLE_ACCOUNTANT);
    $can = app(NavigationPermissions::class)->for($accountant);

    expect($can['fees.view'])->toBeTrue()
        ->and($can['admission.manage'])->toBeFalse()
        ->and($can['students.view'])->toBeTrue()
        ->and($can['admin.dashboard'])->toBeFalse()
        ->and($can['search.use'])->toBeFalse()
        ->and($can['notifications.view'])->toBeFalse()
        ->and($can['branding.update'])->toBeFalse();

    [$teacher] = tenantWith(Tenant::ROLE_STAFF);
    $can = app(NavigationPermissions::class)->for($teacher);
    expect($can['users.manage'])->toBeTrue()
        ->and($can['admin.dashboard'])->toBeFalse();

    [$student] = tenantWith(Tenant::ROLE_STUDENT);
    expect(app(NavigationPermissions::class)->for($student)['users.manage'])->toBeFalse();
});

test('admin dashboard shows academic setup checklist with direct setup links', function () {
    [$owner, $tenant] = tenantWith(Tenant::ROLE_OWNER);

    $this->actingAs($owner)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/dashboard')
            ->where('setupChecklist.progress', 0)
            ->where('setupChecklist.total', 5)
            ->where('setupChecklist.steps.0.href', '/admin/academic-sessions')
            ->where('setupChecklist.steps.4.href', '/admin/staff'));
});

test('navigation capabilities are empty for guests', function () {
    expect(app(NavigationPermissions::class)->for(null))->toBe([]);
});

test('navigation capabilities are shared with Inertia pages', function () {
    [$owner, $tenant] = tenantWith(Tenant::ROLE_OWNER);

    $this->actingAs($owner)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.users.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.can', fn (Collection $can) => $can->get('admin.dashboard') === true
                && $can->get('admission.manage') === true
                && $can->get('students.view') === true
                && $can->get('student.portal') === false));
});

test('staff search never returns students or parents of the tenant', function () {
    [$owner, $tenant] = tenantWith(Tenant::ROLE_OWNER);

    $teacher = User::factory()->create(['name' => 'Zubair Teacher']);
    $studentUser = User::factory()->create(['name' => 'Zubair Student']);
    $parentUser = User::factory()->create(['name' => 'Zubair Parent']);
    $tenant->users()->attach($teacher->id, ['role' => Tenant::ROLE_STAFF]);
    $tenant->users()->attach($studentUser->id, ['role' => Tenant::ROLE_STUDENT]);
    $tenant->users()->attach($parentUser->id, ['role' => Tenant::ROLE_PARENT]);

    $outsider = User::factory()->create(['name' => 'Zubair Outsider']);

    $titles = collect(
        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->getJson(route('admin.search', ['q' => 'Zubair', 'category' => 'staff']))
            ->assertOk()
            ->json('results.staff'),
    )->pluck('title');

    expect($titles)->toContain('Zubair Teacher')
        ->not->toContain('Zubair Student')
        ->not->toContain('Zubair Parent')
        ->not->toContain($outsider->name);
});

test('notifications are not fabricated and other tenants stay hidden', function () {
    [$owner, $tenant] = tenantWith(Tenant::ROLE_OWNER);
    $otherTenant = Tenant::create(['name' => 'Other Notification Tenant']);

    DB::table('notifications')->insert([
        'id' => (string) Str::uuid(),
        'type' => 'App\\Notifications\\Test',
        'notifiable_type' => User::class,
        'notifiable_id' => $owner->id,
        'data' => json_encode(['tenant_id' => $otherTenant->id, 'title' => 'Foreign tenant notice']),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $response = $this->actingAs($owner)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->getJson(route('admin.notifications.index'))
        ->assertOk();

    expect(collect($response->json('notifications'))->pluck('title'))->not->toContain('Foreign tenant notice');

    // Opening the panel must not write placeholder rows into the database.
    expect(DB::table('notifications')->where('notifiable_id', $owner->id)->count())->toBe(1);
});

test('accountants cannot reach admin search or notifications', function () {
    [$accountant, $tenant] = tenantWith(Tenant::ROLE_ACCOUNTANT);

    $this->actingAs($accountant)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->getJson(route('admin.search', ['q' => 'ab']))
        ->assertForbidden();

    $this->actingAs($accountant)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->getJson(route('admin.notifications.index'))
        ->assertForbidden();
});

// Guest language comes from the session (LocaleManager); signed-in users use their saved preference.
test('the guest session locale switches server messages to Urdu', function () {
    $this->withSession(['locale' => 'ur'])
        ->post(route('login.store'), ['email' => '', 'password' => ''])
        ->assertSessionHasErrors(['email' => 'ای میل درکار ہے۔']);
});

test('unsupported session locale values are ignored', function () {
    $this->withSession(['locale' => 'xx'])
        ->post(route('login.store'), ['email' => '', 'password' => ''])
        ->assertSessionHasErrors(['email' => 'The email field is required.']);
});

test('a recently published notice appears as a live alert', function () {
    [$owner, $tenant] = tenantWith(Tenant::ROLE_OWNER);

    Notice::create([
        'title' => 'Eid holidays announced',
        'body' => 'The madrasa will be closed for Eid.',
        'type' => 'general',
        'is_published' => true,
        'published_at' => now()->subDay(),
    ]);

    $alerts = collect(
        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->getJson(route('admin.notifications.index'))
            ->assertOk()
            ->json('notifications'),
    );

    expect($alerts->pluck('title'))->toContain('Eid holidays announced');
});

<?php

use App\Models\Tenant;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guest locale selection is session-backed and shared through Inertia', function () {
    $this->from(route('login'))
        ->post(route('locale.update'), ['locale' => 'ur'])
        ->assertRedirect(route('login'))
        ->assertSessionHas('locale', 'ur');

    $this->get(route('login'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('locale', 'ur')
            ->where('direction', 'rtl')
            ->has('supportedLocales', 3));
});

test('tenant default applies unless the authenticated user has a preference', function () {
    $admin = User::factory()->create();
    $tenant = Tenant::create([
        'name' => 'Locale Madrasa',
        'default_locale' => 'ar',
    ]);
    $tenant->users()->attach($admin->id, ['role' => Tenant::ROLE_OWNER]);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.settings.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('locale', 'ar')
            ->where('direction', 'rtl')
            ->where('settings.default_locale', 'ar'));

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->from(route('admin.settings.edit'))
        ->post(route('locale.update'), ['locale' => 'ur'])
        ->assertRedirect(route('admin.settings.edit'));

    expect($admin->refresh()->locale)->toBe('ur');

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('admin.settings.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('locale', 'ur')
            ->where('direction', 'rtl'));
});

test('unsupported locales are rejected without changing the saved preference', function () {
    $admin = User::factory()->create(['locale' => 'en']);

    $this->actingAs($admin)
        ->from(route('login'))
        ->post(route('locale.update'), ['locale' => 'fr'])
        ->assertSessionHasErrors('locale');

    expect($admin->refresh()->locale)->toBe('en');
});

test('branding settings can change the tenant default locale', function () {
    $admin = User::factory()->create();
    $tenant = Tenant::create([
        'name' => 'Locale Madrasa',
        'default_locale' => 'en',
    ]);
    $tenant->users()->attach($admin->id, ['role' => Tenant::ROLE_OWNER]);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->from(route('admin.settings.edit'))
        ->patch(route('admin.settings.update'), [
            'name' => $tenant->name,
            'tagline' => '',
            'contact_email' => '',
            'contact_phone' => '',
            'address' => '',
            'timezone' => 'Asia/Karachi',
            'default_locale' => 'ar',
        ])
        ->assertSessionHasNoErrors();

    expect($tenant->refresh()->default_locale)->toBe('ar');
});

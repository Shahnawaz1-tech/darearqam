<?php

use App\Models\Tenant;
use App\Models\User;

test('guest locale preference is stored in session and rejects unsupported locales', function () {
    $this->postJson(route('locale.update'), ['locale' => 'ur'])
        ->assertOk()
        ->assertJson([
            'locale' => 'ur',
            'direction' => 'rtl',
        ])
        ->assertSessionHas('locale', 'ur');

    $this->postJson(route('locale.update'), ['locale' => 'fr'])
        ->assertUnprocessable();
});

test('authenticated user locale preference is persisted', function () {
    $user = User::factory()->create();
    $tenant = Tenant::create([
        'name' => 'Locale Test Madrasa',
        'default_locale' => 'ar',
    ]);
    $tenant->users()->attach($user->id, ['role' => Tenant::ROLE_OWNER]);

    $this->actingAs($user)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->postJson(route('locale.update'), ['locale' => 'ur'])
        ->assertOk()
        ->assertJson([
            'locale' => 'ur',
            'direction' => 'rtl',
        ]);

    expect($user->fresh()->locale)->toBe('ur');
});

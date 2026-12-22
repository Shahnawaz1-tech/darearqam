<?php

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;

test('only a platform owner may clear application caches', function () {
    Artisan::shouldReceive('call')->once()->with('optimize:clear')->andReturn(0);

    $owner = User::factory()->create(['is_platform_admin' => true]);
    $tenant = Tenant::create(['name' => 'Dar-e-Arqam']);
    $tenant->users()->attach($owner->id, ['role' => Tenant::ROLE_OWNER]);

    $this->actingAs($owner)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('maintenance.clear'))
        ->assertRedirect(route('admin.dashboard'));
});

test('tenant admins cannot clear application caches', function () {
    Artisan::shouldReceive('call')->never();

    $admin = User::factory()->create();
    $tenant = Tenant::create(['name' => 'Dar-e-Arqam']);
    $tenant->users()->attach($admin->id, ['role' => Tenant::ROLE_ADMIN]);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('maintenance.clear'))
        ->assertForbidden();
});

test('a madrasa owner who is not a platform admin cannot clear application caches', function () {
    Artisan::shouldReceive('call')->never();

    $owner = User::factory()->create();
    $tenant = Tenant::create(['name' => 'Dar-e-Arqam']);
    $tenant->users()->attach($owner->id, ['role' => Tenant::ROLE_OWNER]);

    $this->actingAs($owner)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('maintenance.clear'))
        ->assertForbidden();
});

test('the cache clear endpoint does not accept GET', function () {
    $this->get('/clear')->assertStatus(405);
});

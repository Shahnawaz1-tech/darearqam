<?php

use App\Models\PlatformAuditLog;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoAccountsSeeder;
use Database\Seeders\DemoSuperAdminSeeder;
use RuntimeException;

test('normal database seeding does not add demo accounts or academic records', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    $this->assertDatabaseMissing('users', ['email' => 'admin@darearqam.test']);
    $this->assertDatabaseMissing('users', ['email' => 'student@darearqam.test']);
    $this->assertDatabaseMissing('tenants', ['name' => 'Dar-e-Arqam Demo Madrasa']);
    $this->assertDatabaseCount('students', 0);
});

test('demo accounts cannot be seeded in production', function () {
    app()['env'] = 'production';

    expect(fn () => app(DemoAccountsSeeder::class)->run())
        ->toThrow(RuntimeException::class, 'Demo accounts must not be seeded in production.');
});

test('the demo super admin signs in to the platform area and belongs to no madrasa', function () {
    $this->seed(DemoSuperAdminSeeder::class);
    $this->seed(DemoSuperAdminSeeder::class);

    $superAdmin = User::query()->sole();
    expect($superAdmin->email)->toBe(DemoSuperAdminSeeder::EMAIL)
        ->and($superAdmin->isPlatformAdmin())->toBeTrue()
        ->and($superAdmin->tenants()->exists())->toBeFalse()
        ->and(PlatformAuditLog::query()->where('action', 'owner_added')->count())->toBe(1);

    $this->post(route('login.store'), ['email' => DemoSuperAdminSeeder::EMAIL, 'password' => DemoAccountsSeeder::PASSWORD])->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($superAdmin);
    $this->get(route('dashboard'))->assertRedirect(route('platform.home'));
    $this->get(route('platform.home'))->assertOk();
});

test('the demo accounts come with the super admin, who is the only one on the platform', function () {
    $this->seed(DemoAccountsSeeder::class);

    expect(User::query()->count())->toBe(5)
        ->and(User::query()->where('is_platform_admin', true)->pluck('email')->all())->toBe([DemoSuperAdminSeeder::EMAIL]);
});

test('the demo super admin is refused on any server', function (string $environment) {
    app()['env'] = $environment;

    expect(fn () => app(DemoSuperAdminSeeder::class)->run())->toThrow(RuntimeException::class);
    $this->assertDatabaseCount('users', 0);
})->with(['production', 'staging']);

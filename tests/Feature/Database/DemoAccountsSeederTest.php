<?php

use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoAccountsSeeder;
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

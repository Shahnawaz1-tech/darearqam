<?php

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

test('registration screen offers available schools', function () {
    Tenant::create(['name' => 'Dar-e-Arqam']);
    $this->get(route('register'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/register')
            ->has('tenants', 1)
            ->where('accountTypes', ['student', 'parent', 'teacher', 'staff']));
});

test('registration success screen is available to guests', function () {
    $this->get(route('registration.success'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('auth/registration-success'));
});

test('public registration creates a pending account without authenticating or assigning membership', function () {
    Notification::fake();
    $tenant = Tenant::create(['name' => 'Dar-e-Arqam']);

    $this->post(route('register.store'), [
        'name' => 'Ayesha Khan', 'email' => 'PARENT@EXAMPLE.COM', 'phone' => '03001234567',
        'account_type' => 'parent', 'tenant_id' => $tenant->id,
        'password' => 'Strong!Pass123', 'password_confirmation' => 'Strong!Pass123',
        'role' => 'owner', 'is_active' => true,
    ])->assertRedirect(route('registration.success', absolute: false));

    $user = User::query()->where('email', 'parent@example.com')->firstOrFail();
    $this->assertGuest();
    expect($user->registration_status)->toBe('pending')
        ->and($user->registration_role)->toBe('parent')
        ->and($user->registration_tenant_id)->toBe($tenant->id)
        ->and($user->is_parent_account)->toBeTrue()
        ->and(Hash::check('Strong!Pass123', $user->password))->toBeTrue()
        ->and($user->tenants()->exists())->toBeFalse();
    Notification::assertSentTo($user, VerifyEmail::class);
    $this->assertDatabaseHas('user_approval_logs', ['user_id' => $user->id, 'action' => 'submitted', 'new_status' => 'pending']);
});

test('registration rejects privileged or unsupported roles', function () {
    $tenant = Tenant::create(['name' => 'Dar-e-Arqam']);
    $this->from(route('register'))->post(route('register.store'), [
        'name' => 'User', 'email' => 'user@example.com', 'tenant_id' => $tenant->id,
        'account_type' => 'owner', 'password' => 'Strong!Pass123', 'password_confirmation' => 'Strong!Pass123',
    ])->assertSessionHasErrors('account_type');
    $this->assertDatabaseCount('users', 0);
});

test('registration requires a valid tenant and confirmed password', function () {
    $this->from(route('register'))->post(route('register.store'), [
        'name' => 'User', 'email' => 'user@example.com', 'account_type' => 'student',
        'tenant_id' => 999, 'password' => 'Strong!Pass123', 'password_confirmation' => 'different',
    ])->assertSessionHasErrors(['tenant_id', 'password']);
    $this->assertDatabaseCount('users', 0);
});

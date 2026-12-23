<?php

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

test('registration screen names only the madrasa in the link', function () {
    config(['madrasa.public_tenant_id' => null]);
    $madrasa = Tenant::create(['name' => 'Dar-e-Arqam']);
    Tenant::create(['name' => 'Private Customer']);

    $this->get(route('register'))->assertOk()->assertDontSee('Private Customer')->assertInertia(fn (Assert $page) => $page
        ->component('auth/register')->where('madrasa', null)->missing('tenants')
        ->where('accountTypes', ['student', 'parent', 'teacher', 'staff']));
    $this->get(route('register', ['madrasa' => 'dar-e-arqam']))->assertInertia(fn (Assert $page) => $page->where('madrasa.name', 'Dar-e-Arqam'));

    $madrasa->forceFill(['status' => Tenant::STATUS_PENDING])->save();
    $this->get(route('register', ['madrasa' => 'dar-e-arqam']))->assertInertia(fn (Assert $page) => $page->where('madrasa', null));
});

test('nobody can register with a madrasa that is not open', function (string $status) {
    Tenant::create(['name' => 'Closed'])->forceFill(['status' => $status])->save();

    $this->post(route('register.store'), [
        'name' => 'User', 'email' => 'user@example.com', 'account_type' => 'student', 'madrasa_code' => 'closed',
        'password' => 'Strong!Pass123', 'password_confirmation' => 'Strong!Pass123',
    ])->assertSessionHasErrors('madrasa_code');
    $this->assertDatabaseCount('users', 0);
})->with(['pending', 'suspended', 'rejected']);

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
        'account_type' => 'parent', 'madrasa_code' => ' Dar-E-Arqam ',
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
        'name' => 'User', 'email' => 'user@example.com', 'madrasa_code' => $tenant->slug,
        'account_type' => 'owner', 'password' => 'Strong!Pass123', 'password_confirmation' => 'Strong!Pass123',
    ])->assertSessionHasErrors('account_type');
    $this->assertDatabaseCount('users', 0);
});

test('registration requires a valid tenant and confirmed password', function () {
    $this->from(route('register'))->post(route('register.store'), [
        'name' => 'User', 'email' => 'user@example.com', 'account_type' => 'student',
        'madrasa_code' => 'no-such-madrasa', 'password' => 'Strong!Pass123', 'password_confirmation' => 'different',
    ])->assertSessionHasErrors(['madrasa_code', 'password']);
    $this->assertDatabaseCount('users', 0);
});

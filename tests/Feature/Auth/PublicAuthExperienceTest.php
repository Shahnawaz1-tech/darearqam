<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

test('forgot password responds the same for known, unknown and throttled emails', function () {
    Notification::fake();
    $user = User::factory()->create();
    $message = 'If an account exists for that email address, we have sent a password reset link.';

    foreach ([$user->email, 'nobody@example.test', $user->email] as $email) {
        $this->from(route('password.request'))->post(route('password.email'), ['email' => $email])
            ->assertRedirect(route('password.request'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', $message);
    }

    Notification::assertSentToTimes($user, ResetPassword::class, 1);
});

test('password reset requests are rate limited per address', function () {
    foreach (range(1, 6) as $attempt) {
        $this->post(route('password.email'), ['email' => "nobody{$attempt}@example.test"]);
    }

    $this->post(route('password.email'), ['email' => 'nobody@example.test'])->assertTooManyRequests();
});

test('a throttled Inertia login shows a form error instead of an error page', function () {
    $user = User::factory()->create();

    foreach (range(1, 5) as $attempt) {
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong']);
    }

    $this->from(route('login'))
        ->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong'], ['X-Inertia' => 'true'])
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors('email');
    $this->assertGuest();
});

test('remember me issues a remember cookie only when asked', function () {
    $user = User::factory()->create();
    $cookie = auth()->guard('web')->getRecallerName();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertCookieMissing($cookie);
    auth()->logout();
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password', 'remember' => 'on'])->assertCookie($cookie);
});

test('the confirm password screen renders and checks the password', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('password.confirm'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('auth/confirm-password'));
    $this->post(route('password.confirm.store'), ['password' => 'wrong'])->assertSessionHasErrors('password');
});

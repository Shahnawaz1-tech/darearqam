<?php

use App\Models\Student;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    // As on a public server: Laravel then keeps every reason to itself.
    config(['app.debug' => false]);
    Route::middleware('web')->group(function (): void {
        Route::any('/try/locked', fn () => abort(422, __('Published results are locked. Ask an admin to correct or unpublish them.')));
        Route::any('/try/empty', fn () => abort(404, __('There are no salary slips for this month.')));
        Route::any('/try/plain', fn () => abort(403));
        Route::any('/try/policy', fn () => throw new AuthorizationException);
        Route::any('/try/policy-with-reason', fn () => throw new AuthorizationException(__('You cannot enter marks for this student.')));
        Route::any('/try/record', fn () => Student::query()->findOrFail(987654));
        Route::any('/try/crash', fn () => throw new RuntimeException('SECRET inside'));
        Route::any('/try/closed', fn () => abort(503, 'SECRET inside'));
    });
});

test('a page that is refused says why', function (string $address, int $status, string $reason) {
    $this->get($address)->assertStatus($status)->assertSee($reason)->assertDontSee('SECRET')->assertDontSee('Student]')->assertDontSee('The route');
})->with([
    'our reason' => ['/try/locked', 422, 'Published results are locked.'],
    'our reason for an empty list' => ['/try/empty', 404, 'There are no salary slips for this month.'],
    'no reason given' => ['/try/plain', 403, 'You may not open or change this.'],
    'refused by a policy' => ['/try/policy', 403, 'You may not open or change this.'],
    'refused by a policy with a reason' => ['/try/policy-with-reason', 403, 'You cannot enter marks for this student.'],
    'a record that is not there' => ['/try/record', 404, 'This was not found.'],
    'an address that is not there' => ['/nowhere/at/all', 404, 'This was not found.'],
    'a crash' => ['/try/crash', 500, 'Something went wrong on our side.'],
    'closed for work' => ['/try/closed', 503, 'We are working on the site.'],
]);

test('it speaks the language of the reader, from the right side', function () {
    $this->actingAs(User::factory()->create(['locale' => 'ur']))->get('/try/plain')->assertForbidden()
        ->assertSee('آپ کو یہ کھولنے یا بدلنے کی اجازت نہیں۔')->assertSee('dir="rtl"', false);
});

test('whoever pressed a button stays on the page and reads the reason there', function (string $address, string $reason) {
    $this->from('/try/form')->post($address, [], ['X-Inertia' => 'true'])
        ->assertStatus(303)->assertRedirect('/try/form')->assertSessionHasErrors(['refused' => $reason]);
})->with([
    ['/try/locked', 'Published results are locked. Ask an admin to correct or unpublish them.'],
    ['/try/record', 'This was not found. It may have been removed, or the address is wrong.'],
    ['/try/plain', 'You may not open or change this.'],
]);

test('programs still get the status, and a crash is never hidden', function () {
    $this->postJson('/try/locked')->assertStatus(422)->assertJsonPath('message', 'Published results are locked. Ask an admin to correct or unpublish them.');
    $this->post('/try/plain')->assertForbidden();
    $this->post('/try/crash', [], ['X-Inertia' => 'true'])->assertStatus(500);
});

<?php

use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use App\Support\BranchMembership;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/** Assign a branch on the membership the user already has in the branch's madrasa. */
function giveBranch(User $user, Branch $branch): void
{
    $madrasa = Tenant::query()->findOrFail($branch->tenant_id);

    expect($madrasa->users()->whereKey($user->getKey())->exists())->toBeTrue('The user must join the madrasa first.');

    app(BranchMembership::class)->assign($madrasa, $user, $branch);
}

/** Add someone to a madrasa, optionally in one of its branches. */
function member(Tenant $madrasa, string $role, ?Branch $branch = null): User
{
    $user = User::factory()->create();
    $madrasa->users()->attach($user, ['role' => $role, 'branch_id' => $branch?->id]);

    return $user->fresh();
}

/**
 * A row that belongs to a madrasa, written without a signed-in user.
 *
 * @template TModel of Model
 *
 * @param  class-string<TModel>  $model
 * @param  array<string, mixed>  $attributes
 * @return TModel
 */
function owned(Tenant $madrasa, string $model, array $attributes): Model
{
    $row = new $model;
    $row->forceFill(['tenant_id' => $madrasa->id, ...$attributes]);
    $model::withoutEvents(fn () => $row->save());

    return $row;
}

/** Use the app as this person, inside this madrasa. */
function openAs(User $user, Tenant $madrasa): TestCase
{
    return test()->actingAs($user)->withSession(['current_tenant_id' => $madrasa->id]);
}

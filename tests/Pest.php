<?php

use App\Models\Branch;
use App\Models\Madrasa;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentFeeInvoice;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Finance\FeeLedger;
use App\Support\BranchMembership;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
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

/**
 * A madrasa for money tests: an owner, an accountant, two branches with a
 * branch admin each, and one student in each branch. It becomes the open one.
 *
 * @return array{tenant: Tenant, owner: User, accountant: User, main: array{branch: Branch, admin: User, class: MadrasaClass, student: Student}, second: array{branch: Branch, admin: User, class: MadrasaClass, student: Student}}
 */
function moneyMadrasa(string $name): array
{
    $tenant = Tenant::create(['name' => $name]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
    $parent = Madrasa::create(['name' => $name, 'slug' => str($name)->slug()]);
    $data = ['tenant' => $tenant, 'owner' => member($tenant, Tenant::ROLE_OWNER), 'accountant' => member($tenant, Tenant::ROLE_ACCOUNTANT)];

    foreach (['main', 'second'] as $key) {
        $branch = Branch::factory()->create(['madrasa_id' => $parent->id, 'tenant_id' => $tenant->id, 'name' => "{$name} {$key}"]);
        $class = MadrasaClass::create(['name' => "{$name} {$key} class", 'branch_id' => $branch->id, 'is_active' => true]);
        $data[$key] = [
            'branch' => $branch,
            'admin' => member($tenant, Tenant::ROLE_BRANCH_ADMIN, $branch),
            'class' => $class,
            'student' => Student::create([
                'name' => "{$name} {$key} student", 'father_name' => 'Father', 'status' => 'active',
                'branch_id' => $branch->id, 'class_id' => $class->id, 'admission_date' => '2026-01-05',
            ]),
        ];
    }

    return $data;
}

/** One unpaid bill, made the way the office makes it. */
function billFor(Student $student, User $by, int $amount = 1000, ?string $month = null, ?string $due = null): StudentFeeInvoice
{
    return app(FeeLedger::class)->open($student, ['title' => 'Fee', 'amount' => $amount, 'month' => $month, 'due_date' => $due], $by);
}

/**
 * What the payment form sends.
 *
 * @param  array<string, mixed>  $changes
 * @return array<string, mixed>
 */
function paymentForm(int $amount, array $changes = []): array
{
    return ['amount' => $amount, 'paid_at' => app(TenantContext::class)->today()->toDateString(), 'method' => 'cash', 'request_key' => (string) Str::uuid(), ...$changes];
}

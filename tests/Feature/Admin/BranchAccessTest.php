<?php

use App\Models\Branch;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentSection;
use App\Models\Tenant;
use App\Models\User;
use App\Support\BranchMembership;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Inertia\Testing\AssertableInertia as Assert;

function actingInBranchMadrasa(Tenant $tenant): void
{
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
}

function branchPerson(Tenant $tenant, string $name, string $role, ?Branch $branch = null): User
{
    $user = User::factory()->create(['name' => $name])->fresh();
    $tenant->users()->attach($user->id, ['role' => $role, 'branch_id' => $branch?->id]);

    return $user;
}

/** One madrasa with two branches, something in each, and something in neither. */
function branchMadrasa(string $name): array
{
    $tenant = Tenant::create(['name' => $name]);
    actingInBranchMadrasa($tenant);
    $data = ['tenant' => $tenant];

    foreach (['north' => 'North', 'south' => 'South', 'none' => 'Unassigned'] as $key => $label) {
        $branch = $key === 'none' ? null : Branch::factory()->create(['madrasa_id' => null, 'tenant_id' => $tenant->id, 'name' => $label]);
        $class = MadrasaClass::create(['name' => "$name $label Class", 'type' => 'general', 'session' => '2026', 'branch_id' => $branch?->id, 'is_active' => true]);
        $section = StudentSection::create(['tenant_id' => $tenant->id, 'class_id' => $class->id, 'branch_id' => null, 'name' => "$label Section", 'is_active' => true]);
        $student = Student::create(['name' => "$name $label Student", 'status' => 'active', 'branch_id' => $branch?->id, 'class_id' => $class->id]);
        $teacher = branchPerson($tenant, "$name $label Teacher", Tenant::ROLE_STAFF, $branch);
        $data[$key] = compact('branch', 'class', 'section', 'student', 'teacher');
    }

    $data['owner'] = branchPerson($tenant, "$name Owner", Tenant::ROLE_OWNER);
    $data['northAdmin'] = branchPerson($tenant, "$name North Admin", Tenant::ROLE_BRANCH_ADMIN, $data['north']['branch']);
    $data['newAdmin'] = branchPerson($tenant, "$name New Admin", Tenant::ROLE_BRANCH_ADMIN);

    return $data;
}

function openAs($test, array $data, string $who, string $url)
{
    return $test->actingAs($data[$who])->withSession(['current_tenant_id' => $data['tenant']->id])->get($url);
}

/** @return list<string> */
function namesOn($test, array $data, string $who, string $url, string $prop): array
{
    $names = [];
    openAs($test, $data, $who, $url)->assertOk()->assertInertia(function (Assert $page) use (&$names, $prop): void {
        $rows = data_get($page->toArray()['props'], $prop);
        $names = collect($rows)->pluck('name')->sort()->values()->all();
    });

    return $names;
}

beforeEach(function () {
    $this->other = branchMadrasa('Other');
    $this->data = branchMadrasa('Mine');
});

test('a branch belongs to the membership, so one person can have a different one in each madrasa', function () {
    $person = $this->data['northAdmin'];
    $theirs = $this->other['south']['branch'];
    $this->other['tenant']->users()->attach($person->id, ['role' => Tenant::ROLE_STAFF, 'branch_id' => $theirs->id]);

    actingInBranchMadrasa($this->data['tenant']);
    expect($person->branch_id)->toBe($this->data['north']['branch']->id);

    actingInBranchMadrasa($this->other['tenant']);
    expect($person->branch_id)->toBe($theirs->id);

    app(TenantContext::class)->initialize(new Collection, null);
    expect($person->branch_id)->toBeNull();
});

test('a branch of another madrasa cannot be assigned', function () {
    expect(fn () => app(BranchMembership::class)->assign($this->data['tenant'], $this->data['northAdmin'], $this->other['north']['branch']))
        ->toThrow(InvalidArgumentException::class);
});

test('a branch with people in it cannot be deleted from under them', function () {
    expect(fn () => $this->data['north']['branch']->delete())->toThrow(QueryException::class);
});

dataset('branch screens', [
    'classes' => ['admin.classes.index', 'classes', 'Class'],
    'sections' => ['admin.sections.index', 'sections', 'Section'],
    'staff' => ['admin.staff.index', 'staff', 'Teacher'],
    'admission classes' => ['admin.admission.create', 'classes', 'Class'],
]);

test('a branch admin sees only their branch, and nothing until they have one', function (string $route, string $prop, string $kind) {
    $expected = fn (string $label): string => $kind === 'Section' ? "$label Section" : "Mine $label $kind";

    expect(namesOn($this, $this->data, 'northAdmin', route($route), $prop))->toBe([$expected('North')]);
    if ($route === 'admin.admission.create') {
        openAs($this, $this->data, 'newAdmin', route($route))->assertForbidden();
    } else {
        expect(namesOn($this, $this->data, 'newAdmin', route($route), $prop))->toBe([]);
    }
    expect(namesOn($this, $this->data, 'owner', route($route), $prop))
        ->toBe([$expected('North'), $expected('South'), $expected('Unassigned')]);
})->with('branch screens');

test('the account list shows a branch admin only the people of their branch', function () {
    $pupil = User::factory()->create(['name' => 'Mine North Pupil'])->fresh();
    $this->data['tenant']->users()->attach($pupil->id, ['role' => Tenant::ROLE_STUDENT]);
    actingInBranchMadrasa($this->data['tenant']);
    $this->data['north']['student']->forceFill(['user_id' => $pupil->id])->save();

    expect(namesOn($this, $this->data, 'northAdmin', route('admin.users.index'), 'users.data'))
        ->toBe(['Mine North Admin', 'Mine North Pupil', 'Mine North Teacher']);
    expect(namesOn($this, $this->data, 'newAdmin', route('admin.users.index'), 'users.data'))->toBe([]);
});

test('new registrations are left to the owner and admins', function () {
    openAs($this, $this->data, 'northAdmin', route('admin.user-approvals.index'))->assertForbidden();
    openAs($this, $this->data, 'owner', route('admin.user-approvals.index'))->assertOk();
});

test('search shows a branch admin only their branch', function () {
    $found = fn (string $who): array => collect(openAs($this, $this->data, $who, route('admin.search', ['q' => 'Mine']))->assertOk()->json('results'))
        ->only(['students', 'staff', 'classes'])->flatten(1)->pluck('title')->sort()->values()->all();

    expect($found('northAdmin'))->toBe(['Mine North Admin', 'Mine North Class', 'Mine North Student', 'Mine North Teacher']);
    expect($found('newAdmin'))->toBe([]);

    $classes = openAs($this, $this->data, 'northAdmin', route('admin.search', ['q' => 'Mine', 'category' => 'classes']))->assertOk();
    expect(collect($classes->json('results.classes'))->pluck('title')->all())->toBe(['Mine North Class']);
});

test('ID cards and documents are limited the same way', function () {
    expect(namesOn($this, $this->data, 'northAdmin', route('admin.attendance.id-cards'), 'people.data'))->toBe(['Mine North Student']);
    expect(namesOn($this, $this->data, 'newAdmin', route('admin.attendance.id-cards'), 'people.data'))->toBe([]);
    expect(namesOn($this, $this->data, 'newAdmin', route('admin.documents.index', 'certificates'), 'students.data'))->toBe([]);
    expect(namesOn($this, $this->data, 'newAdmin', route('admin.documents.index', 'certificates'), 'classes'))->toBe([]);
});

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

function openPage($test, array $data, string $who, string $url)
{
    return $test->actingAs($data[$who])->withSession(['current_tenant_id' => $data['tenant']->id])->get($url);
}

/** @return list<string> */
function namesOn($test, array $data, string $who, string $url, string $prop): array
{
    $names = [];
    openPage($test, $data, $who, $url)->assertOk()->assertInertia(function (Assert $page) use (&$names, $prop): void {
        $rows = data_get($page->toArray()['props'], $prop);
        $rows = data_get($rows, 'data', $rows);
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
    // Refused by the model, not by the database: memberships can be in another one than the branch.
    expect(fn () => $this->data['north']['branch']->delete())->toThrow(LogicException::class);
    expect(DB::table('branches')->where('id', $this->data['north']['branch']->id)->exists())->toBeTrue()
        ->and(DB::table('tenant_user')->where('user_id', $this->data['northAdmin']->id)->value('branch_id'))->toBe($this->data['north']['branch']->id);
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
        openPage($this, $this->data, 'newAdmin', route($route))->assertForbidden();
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
    openPage($this, $this->data, 'northAdmin', route('admin.user-approvals.index'))->assertForbidden();
    openPage($this, $this->data, 'owner', route('admin.user-approvals.index'))->assertOk();
});

test('search shows a branch admin only their branch', function () {
    $found = fn (string $who): array => collect(openPage($this, $this->data, $who, route('admin.search', ['q' => 'Mine']))->assertOk()->json('results'))
        ->only(['students', 'staff', 'classes'])->flatten(1)->pluck('title')->sort()->values()->all();

    expect($found('northAdmin'))->toBe(['Mine North Admin', 'Mine North Class', 'Mine North Student', 'Mine North Teacher']);
    expect($found('newAdmin'))->toBe([]);

    $classes = openPage($this, $this->data, 'northAdmin', route('admin.search', ['q' => 'Mine', 'category' => 'classes']))->assertOk();
    expect(collect($classes->json('results.classes'))->pluck('title')->all())->toBe(['Mine North Class']);
});

test('ID cards and documents are limited the same way', function () {
    expect(namesOn($this, $this->data, 'northAdmin', route('admin.attendance.id-cards'), 'people.data'))->toBe(['Mine North Student']);
    expect(namesOn($this, $this->data, 'newAdmin', route('admin.attendance.id-cards'), 'people.data'))->toBe([]);
    expect(namesOn($this, $this->data, 'newAdmin', route('admin.documents.index', 'certificates'), 'students.data'))->toBe([]);
    expect(namesOn($this, $this->data, 'newAdmin', route('admin.documents.index', 'certificates'), 'classes'))->toBe([]);
});

function sendAs($test, array $data, string $who, string $method, string $route, mixed $parameter = [], array $body = [])
{
    return $test->actingAs($data[$who])->withSession(['current_tenant_id' => $data['tenant']->id])
        ->{$method}(route($route, $parameter), $body);
}

test('only the owner and admins manage branches, and only their own', function () {
    $theirs = $this->other['north'];
    $body = ['name' => 'East', 'is_active' => true];

    openPage($this, $this->data, 'northAdmin', route('admin.branches.index'))->assertForbidden();
    sendAs($this, $this->data, 'northAdmin', 'post', 'admin.branches.store', [], $body)->assertForbidden();

    sendAs($this, $this->data, 'owner', 'patch', 'admin.branches.update', $theirs['branch']->id, $body)->assertNotFound();
    sendAs($this, $this->data, 'owner', 'delete', 'admin.branches.destroy', $theirs['branch']->id)->assertNotFound();
    sendAs($this, $this->data, 'owner', 'patch', 'admin.branches.classes.update', $theirs['class']->id, ['branch_id' => null])->assertNotFound();
    sendAs($this, $this->data, 'owner', 'patch', 'admin.branches.classes.update', $this->data['north']['class']->id, ['branch_id' => $theirs['branch']->id])
        ->assertSessionHasErrors('branch_id');
    sendAs($this, $this->data, 'owner', 'patch', 'admin.branches.people.update', $theirs['teacher']->id, ['branch_id' => null])->assertNotFound();

    expect(namesOn($this, $this->data, 'owner', route('admin.branches.index'), 'branches'))->toBe(['North', 'South']);
});

test('a branch can be added, renamed and deleted only while unused', function () {
    sendAs($this, $this->data, 'owner', 'post', 'admin.branches.store', [], ['name' => 'East', 'is_active' => true])->assertSessionHasNoErrors();
    sendAs($this, $this->data, 'owner', 'post', 'admin.branches.store', [], ['name' => 'East', 'is_active' => true])->assertSessionHasErrors('name');

    actingInBranchMadrasa($this->data['tenant']);
    $east = Branch::query()->where('name', 'East')->firstOrFail();
    expect($east->tenant_id)->toBe($this->data['tenant']->id);

    sendAs($this, $this->data, 'owner', 'patch', 'admin.branches.update', $east->id, ['name' => 'West', 'is_active' => false])->assertSessionHasNoErrors();
    sendAs($this, $this->data, 'owner', 'patch', 'admin.branches.classes.update', $this->data['none']['class']->id, ['branch_id' => $east->id])
        ->assertSessionHasErrors('branch_id');
    sendAs($this, $this->data, 'owner', 'delete', 'admin.branches.destroy', $east->id)->assertSessionHasNoErrors();
    sendAs($this, $this->data, 'owner', 'delete', 'admin.branches.destroy', $this->data['north']['branch']->id)->assertSessionHasErrors('branch');

    actingInBranchMadrasa($this->data['tenant']);
    expect(Branch::query()->orderBy('name')->pluck('name')->all())->toBe(['North', 'South']);
});

test('moving a class takes its sections and students with it', function () {
    $unassigned = $this->data['none'];
    $north = $this->data['north']['branch'];

    sendAs($this, $this->data, 'owner', 'patch', 'admin.branches.classes.update', $unassigned['class']->id, ['branch_id' => $north->id])
        ->assertSessionHasNoErrors();

    expect(namesOn($this, $this->data, 'northAdmin', route('admin.classes.index'), 'classes'))
        ->toBe(['Mine North Class', 'Mine Unassigned Class']);

    actingInBranchMadrasa($this->data['tenant']);
    expect($unassigned['section']->fresh()->branch_id)->toBe($north->id)
        ->and($unassigned['student']->fresh()->branch_id)->toBe($north->id)
        ->and($unassigned['student']->activityLogs()->where('action', 'branch_changed')->count())->toBe(1);
});

test('only the owner appoints, moves or removes a branch admin', function () {
    $this->data['admin'] = branchPerson($this->data['tenant'], 'Mine Admin', Tenant::ROLE_ADMIN);
    $teacher = $this->data['south']['teacher'];
    $south = $this->data['south']['branch']->id;
    $north = $this->data['north']['branch']->id;
    $role = fn (User $user) => $this->data['tenant']->users()->whereKey($user->id)->first()->pivot->only('role', 'branch_id');

    // An admin may place staff, but not hand out or move branch admin rights.
    sendAs($this, $this->data, 'admin', 'patch', 'admin.branches.people.update', $teacher->id, ['branch_id' => $north])->assertSessionHasNoErrors();
    sendAs($this, $this->data, 'admin', 'patch', 'admin.branches.people.update', $teacher->id, ['branch_id' => $north, 'branch_admin' => true])->assertForbidden();
    sendAs($this, $this->data, 'admin', 'patch', 'admin.branches.people.update', $this->data['northAdmin']->id, ['branch_id' => $south])->assertForbidden();

    sendAs($this, $this->data, 'owner', 'patch', 'admin.branches.people.update', $teacher->id, ['branch_id' => null, 'branch_admin' => true])
        ->assertSessionHasErrors('branch_id');
    sendAs($this, $this->data, 'owner', 'patch', 'admin.branches.people.update', $teacher->id, ['branch_id' => $south, 'branch_admin' => true])
        ->assertSessionHasNoErrors();
    expect($role($teacher))->toEqual(['role' => Tenant::ROLE_BRANCH_ADMIN, 'branch_id' => $south]);

    sendAs($this, $this->data, 'owner', 'patch', 'admin.branches.people.update', $teacher->id, ['branch_id' => $south, 'branch_admin' => false])
        ->assertSessionHasNoErrors();
    expect($role($teacher))->toEqual(['role' => Tenant::ROLE_STAFF, 'branch_id' => $south]);

    // An owner is never limited to a branch.
    sendAs($this, $this->data, 'owner', 'patch', 'admin.branches.people.update', $this->data['admin']->id, ['branch_id' => $north])->assertNotFound();
});

test('a branch admin picks from the teachers of their own branch and of no branch', function () {
    $names = fn ($teachers): array => collect($teachers)->pluck('name')->sort()->values()->all();

    openPage($this, $this->data, 'northAdmin', '/admin/syllabus')->assertInertia(fn (Assert $page) => $page
        ->where('teachers', fn ($teachers): bool => $names($teachers) === ['Mine North Teacher', 'Mine Unassigned Teacher']));
    openPage($this, $this->data, 'owner', '/admin/syllabus')->assertInertia(fn (Assert $page) => $page->has('teachers', 3));
});

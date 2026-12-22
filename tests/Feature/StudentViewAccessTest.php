<?php

use App\Models\Branch;
use App\Models\Madrasa;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/*
 * Every user here is re-read from the database, as a real request does. The
 * users table gives each account the legacy role "branch_staff" by default,
 * which a freshly created model does not carry.
 */
function viewFixture(): array
{
    $tenant = Tenant::create(['name' => 'View Madrasa']);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
    $class = MadrasaClass::create(['name' => 'Own Class', 'type' => 'general', 'session' => '2026']);
    $otherClass = MadrasaClass::create(['name' => 'Other Class', 'type' => 'general', 'session' => '2026']);
    $member = function (string $role) use ($tenant): User {
        $user = User::factory()->create(['is_parent_account' => $role === Tenant::ROLE_PARENT]);
        $tenant->users()->attach($user->id, ['role' => $role]);

        return $user->fresh();
    };
    $parent = $member(Tenant::ROLE_PARENT);
    $pupil = $member(Tenant::ROLE_STUDENT);
    $teacher = $member(Tenant::ROLE_STAFF);
    $operator = $member(Tenant::ROLE_COMPUTER_OPERATOR);
    DB::table('teacher_class')->insert(['tenant_id' => $tenant->id, 'user_id' => $teacher->id, 'class_id' => $class->id]);
    $own = Student::create(['name' => 'Own Child', 'status' => 'active', 'class_id' => $class->id, 'user_id' => $pupil->id]);
    $other = Student::create(['name' => 'Other Child', 'status' => 'active', 'class_id' => $otherClass->id]);
    StudentGuardian::create(['student_id' => $own->id, 'user_id' => $parent->id, 'name' => $parent->name, 'relationship' => 'Father']);

    return compact('tenant', 'parent', 'pupil', 'teacher', 'operator', 'own', 'other');
}

test('a parent loaded from the database can open their own child and no other', function () {
    $data = viewFixture();
    $this->actingAs($data['parent'])->withSession(['current_tenant_id' => $data['tenant']->id]);

    $this->get(route('parent.children.show', $data['own']))->assertOk();
    $this->get(route('parent.children.show', $data['other']))->assertNotFound();
});

test('only the family and the assigned teacher may view a student', function () {
    $data = viewFixture();
    $can = fn (string $who, string $student) => Gate::forUser($data[$who])->allows('view', $data[$student]);

    expect($can('parent', 'own'))->toBeTrue()
        ->and($can('pupil', 'own'))->toBeTrue()
        ->and($can('teacher', 'own'))->toBeTrue()
        ->and($can('operator', 'own'))->toBeFalse()
        ->and($can('parent', 'other'))->toBeFalse()
        ->and($can('pupil', 'other'))->toBeFalse()
        ->and($can('teacher', 'other'))->toBeFalse();
});

test('a branch on a parent account does not open the other students of that branch', function () {
    $data = viewFixture();
    $madrasa = Madrasa::create(['name' => 'View Parent', 'slug' => 'view-parent']);
    $branch = Branch::factory()->create(['madrasa_id' => $madrasa->id, 'tenant_id' => $data['tenant']->id]);
    $data['other']->forceFill(['branch_id' => $branch->id])->save();
    $data['parent']->forceFill(['branch_id' => $branch->id])->save();

    expect(Gate::forUser($data['parent']->fresh())->allows('view', $data['other']))->toBeFalse();
});

<?php

use App\Models\Branch;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentActivityLog;
use App\Models\StudentGuardian;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Inertia\Testing\AssertableInertia as Assert;

/** A login that already exists in a madrasa. */
function existingLogin(Tenant $madrasa, string $role, string $email, ?string $name = null): User
{
    $user = User::factory()->create(['email' => $email, 'name' => $name ?? $email, 'phone' => '03001112223'])->fresh();
    $user->forceFill(['is_parent_account' => $role === Tenant::ROLE_PARENT])->save();
    $madrasa->users()->attach($user->id, ['role' => $role]);

    return $user->fresh();
}

beforeEach(function () {
    $this->madrasa = Tenant::create(['name' => 'Mine']);
    $this->other = Tenant::create(['name' => 'Other']);
    $this->owner = member($this->madrasa, Tenant::ROLE_OWNER);
    app(TenantContext::class)->initialize(new Collection([$this->madrasa]), $this->madrasa);
    $this->north = Branch::factory()->create(['madrasa_id' => null, 'tenant_id' => $this->madrasa->id, 'name' => 'North']);
    $this->south = Branch::factory()->create(['madrasa_id' => null, 'tenant_id' => $this->madrasa->id, 'name' => 'South']);
    $class = MadrasaClass::create(['name' => 'Class', 'type' => 'general', 'session' => '2026', 'branch_id' => $this->north->id, 'is_active' => true]);
    $this->student = Student::create(['name' => 'Ali', 'status' => 'active', 'gender' => 'male', 'branch_id' => $this->north->id, 'class_id' => $class->id]);
    $this->father = StudentGuardian::create(['student_id' => $this->student->id, 'name' => 'Father of Ali', 'relationship' => 'Father', 'phone' => '0300', 'is_primary' => true]);
    $this->parent = existingLogin($this->madrasa, Tenant::ROLE_PARENT, 'father@example.test', 'Walid');
    $this->pupil = existingLogin($this->madrasa, Tenant::ROLE_STUDENT, 'ali@example.test', 'Ali Login');
    $this->link = fn (User $actor, array $data) => openAs($actor, $this->madrasa)
        ->from('/admin/students/'.$this->student->id)->post(route('admin.students.logins.store', $this->student), $data);
});

test('a parent login is linked to the guardian on record and opens the child', function () {
    openAs($this->parent, $this->madrasa)->get(route('parent.children.show', $this->student))->assertNotFound();

    ($this->link)($this->owner, ['type' => 'parent', 'email' => 'Father@Example.test', 'guardian_id' => $this->father->id])->assertSessionHasNoErrors();

    // The guardian's own details stay as the madrasa wrote them.
    expect($this->father->fresh()->only('user_id', 'name', 'phone', 'is_primary'))
        ->toEqual(['user_id' => $this->parent->id, 'name' => 'Father of Ali', 'phone' => '0300', 'is_primary' => true]);
    openAs($this->parent, $this->madrasa)->get(route('parent.children.show', $this->student))->assertOk();
    $log = StudentActivityLog::withoutGlobalScopes()->where('action', 'parent_login_linked')->sole();
    expect($log->user_id)->toBe($this->owner->id)->and($log->metadata['login_id'])->toBe($this->parent->id);

    // Once linked, neither a second login on that guardian nor the same login again.
    existingLogin($this->madrasa, Tenant::ROLE_PARENT, 'second@example.test');
    ($this->link)($this->owner, ['type' => 'parent', 'email' => 'second@example.test', 'guardian_id' => $this->father->id])->assertSessionHasErrors('login');
    ($this->link)($this->owner, ['type' => 'parent', 'email' => 'father@example.test', 'relationship' => 'Father'])->assertSessionHasErrors('login');
    expect(StudentGuardian::withoutGlobalScopes()->count())->toBe(1);
});

test('another parent is added as a guardian, and removing the login closes the child again', function () {
    $mother = existingLogin($this->madrasa, Tenant::ROLE_PARENT, 'mother@example.test', 'Umm Ali');
    ($this->link)($this->owner, ['type' => 'parent', 'email' => 'mother@example.test'])->assertSessionHasErrors('relationship');
    ($this->link)($this->owner, ['type' => 'parent', 'email' => 'mother@example.test', 'relationship' => 'Mother'])->assertSessionHasNoErrors();

    $guardian = StudentGuardian::withoutGlobalScopes()->where('user_id', $mother->id)->sole();
    expect($guardian->only('name', 'relationship', 'is_primary', 'tenant_id'))
        ->toEqual(['name' => 'Umm Ali', 'relationship' => 'Mother', 'is_primary' => false, 'tenant_id' => $this->madrasa->id]);
    openAs($mother, $this->madrasa)->get(route('parent.children.show', $this->student))->assertOk();

    openAs($this->owner, $this->madrasa)->delete(route('admin.students.logins.destroy-parent', [$this->student, $guardian]))->assertSessionHasNoErrors();
    expect($guardian->fresh()->user_id)->toBeNull()->and($guardian->fresh()->name)->toBe('Umm Ali');
    openAs($mother, $this->madrasa)->get(route('parent.children.show', $this->student))->assertNotFound();
});

test('a student login moves from its empty application to the admitted student', function () {
    // The first visit creates the empty application.
    openAs($this->pupil, $this->madrasa)->get('/student/dashboard')->assertInertia(fn (Assert $page) => $page->component('student/pending-admission'));
    $blank = Student::withoutGlobalScopes()->where('user_id', $this->pupil->id)->sole();

    ($this->link)($this->owner, ['type' => 'student', 'email' => 'ali@example.test'])->assertSessionHasNoErrors();

    expect($this->student->fresh()->user_id)->toBe($this->pupil->id)
        ->and($blank->fresh()->trashed())->toBeTrue()
        ->and($blank->fresh()->user_id)->toBeNull();
    openAs($this->pupil, $this->madrasa)->get('/student/dashboard')->assertInertia(fn (Assert $page) => $page->component('student/dashboard'));
    expect(Student::withoutGlobalScopes()->count())->toBe(2);

    openAs($this->owner, $this->madrasa)->delete(route('admin.students.logins.destroy-student', $this->student))->assertSessionHasNoErrors();
    expect($this->student->fresh()->user_id)->toBeNull();
    openAs($this->pupil, $this->madrasa)->get('/student/dashboard')->assertInertia(fn (Assert $page) => $page->component('student/pending-admission'));
});

test('a login that belongs to a real student is never taken from them', function (array $state, bool $archived) {
    $holder = Student::create(['name' => 'Holder', 'gender' => 'male', 'user_id' => $this->pupil->id, ...$state]);
    if ($archived) {
        $holder->delete();
    }

    ($this->link)($this->owner, ['type' => 'student', 'email' => 'ali@example.test'])->assertSessionHasErrors('login');
    expect($this->student->fresh()->user_id)->toBeNull()
        ->and(Student::withoutGlobalScopes()->findOrFail($holder->id)->user_id)->toBe($this->pupil->id);
})->with([
    'admitted' => [['status' => 'active'], false],
    'application already filled in' => [['status' => 'pending_admission', 'father_name' => 'Someone'], false],
    'archived' => [['status' => 'active'], true],
]);

test('a student login that would link itself again by email is not removed', function () {
    $this->student->update(['user_id' => $this->pupil->id, 'email' => 'ALI@example.test']);
    openAs($this->owner, $this->madrasa)->delete(route('admin.students.logins.destroy-student', $this->student))->assertSessionHasErrors('login');
    expect($this->student->fresh()->user_id)->toBe($this->pupil->id);
});

test('only a login of this madrasa in the right role can be found or linked', function () {
    existingLogin($this->other, Tenant::ROLE_PARENT, 'outside@example.test', 'Walid Outside');
    existingLogin($this->madrasa, Tenant::ROLE_STAFF, 'teacher@example.test', 'Walid Teacher');
    $search = fn (string $type, string $q) => openAs($this->owner, $this->madrasa)
        ->getJson(route('admin.students.logins.index', ['student' => $this->student, 'type' => $type, 'q' => $q]))->assertOk()->json('results.*.email');

    expect($search('parent', 'Walid'))->toBe(['father@example.test'])
        ->and($search('parent', '0300111'))->toBe(['father@example.test'])
        ->and($search('student', 'Walid'))->toBe([])
        ->and($search('parent', '%%'))->toBe([]);

    foreach (['outside@example.test', 'teacher@example.test', 'ali@example.test', 'nobody@example.test'] as $email) {
        ($this->link)($this->owner, ['type' => 'parent', 'email' => $email, 'guardian_id' => $this->father->id])
            ->assertSessionHasErrors(['login' => __('No parent login with this email was found in this madrasa.')]);
    }
    expect($this->father->fresh()->user_id)->toBeNull();
});

test('students and guardians of another madrasa or student are out of reach', function () {
    $foreign = owned($this->other, Student::class, ['name' => 'Foreign', 'status' => 'active', 'gender' => 'male']);
    $foreignGuardian = owned($this->other, StudentGuardian::class, ['student_id' => $foreign->id, 'name' => 'Theirs', 'relationship' => 'Father']);
    $sibling = Student::create(['name' => 'Umar', 'status' => 'active', 'gender' => 'male']);
    $as = fn () => openAs($this->owner, $this->madrasa);

    $as()->getJson(route('admin.students.logins.index', ['student' => $foreign->id, 'type' => 'parent', 'q' => 'father']))->assertNotFound();
    $as()->post(route('admin.students.logins.store', $foreign->id), ['type' => 'parent', 'email' => 'father@example.test', 'relationship' => 'Father'])->assertNotFound();
    $as()->delete(route('admin.students.logins.destroy-parent', [$foreign->id, $foreignGuardian->id]))->assertNotFound();
    $as()->delete(route('admin.students.logins.destroy-parent', [$this->student, $foreignGuardian->id]))->assertNotFound();
    $as()->delete(route('admin.students.logins.destroy-parent', [$sibling, $this->father]))->assertNotFound();
    $as()->delete(route('admin.students.logins.destroy-student', $foreign->id))->assertNotFound();
    foreach ([$foreignGuardian->id, 999999] as $id) {
        ($this->link)($this->owner, ['type' => 'parent', 'email' => 'father@example.test', 'guardian_id' => $id])->assertSessionHasErrors('guardian_id');
    }
    $as()->post(route('admin.students.logins.store', $sibling), ['type' => 'parent', 'email' => 'father@example.test', 'guardian_id' => $this->father->id])->assertSessionHasErrors('guardian_id');
});

test('a branch admin links by exact email, in their own branch only', function () {
    $north = member($this->madrasa, Tenant::ROLE_BRANCH_ADMIN, $this->north);
    $south = member($this->madrasa, Tenant::ROLE_BRANCH_ADMIN, $this->south);
    $search = fn (User $who, string $q) => openAs($who, $this->madrasa)
        ->getJson(route('admin.students.logins.index', ['student' => $this->student, 'type' => 'parent', 'q' => $q]));

    expect($search($north, 'Walid')->assertOk()->json('results'))->toBe([])
        ->and($search($north, 'father@')->json('results'))->toBe([])
        ->and($search($north, 'father@example.test')->json('results.*.name'))->toBe(['Walid']);
    $search($south, 'father@example.test')->assertForbidden();
    ($this->link)($south, ['type' => 'parent', 'email' => 'father@example.test', 'guardian_id' => $this->father->id])->assertForbidden();

    // An empty application may only be archived by the owner or an admin.
    $blank = Student::create(['name' => 'Ali Login', 'status' => 'pending_admission', 'gender' => 'other', 'user_id' => $this->pupil->id]);
    ($this->link)($north, ['type' => 'student', 'email' => 'ali@example.test'])->assertSessionHasErrors('login');
    expect($blank->fresh()->trashed())->toBeFalse()->and($blank->fresh()->user_id)->toBe($this->pupil->id);

    ($this->link)($north, ['type' => 'parent', 'email' => 'father@example.test', 'guardian_id' => $this->father->id])->assertSessionHasNoErrors();
    expect($this->father->fresh()->user_id)->toBe($this->parent->id);
    openAs($south, $this->madrasa)->delete(route('admin.students.logins.destroy-parent', [$this->student, $this->father]))->assertForbidden();
});

test('nobody else can see or change the links', function (string $role) {
    $person = $role === Tenant::ROLE_PARENT ? $this->parent : member($this->madrasa, $role);
    openAs($person, $this->madrasa)->getJson(route('admin.students.logins.index', ['student' => $this->student, 'type' => 'parent', 'q' => 'father']))->assertForbidden();
    ($this->link)($person, ['type' => 'parent', 'email' => 'father@example.test', 'guardian_id' => $this->father->id])->assertForbidden();
    openAs($person, $this->madrasa)->delete(route('admin.students.logins.destroy-parent', [$this->student, $this->father]))->assertForbidden();
    openAs($person, $this->madrasa)->delete(route('admin.students.logins.destroy-student', $this->student))->assertForbidden();
    expect($this->father->fresh()->user_id)->toBeNull();
})->with([Tenant::ROLE_STAFF, Tenant::ROLE_ACCOUNTANT, Tenant::ROLE_COMPUTER_OPERATOR, Tenant::ROLE_PARENT, Tenant::ROLE_STUDENT]);

test('the profile shows the logins to those who manage them, with their real state', function () {
    $this->father->update(['user_id' => $this->parent->id]);
    $page = fn (User $who) => openAs($who, $this->madrasa)->get(route('admin.students.show', $this->student))->assertOk();

    $page($this->owner)->assertInertia(fn (Assert $props) => $props
        ->where('logins.student', null)
        ->where('logins.exactEmailOnly', false)
        ->where('logins.parents.0.login', ['name' => 'Walid', 'email' => 'father@example.test', 'state' => 'active'])
        ->missing('guardians.0.user'));

    $this->parent->forceFill(['is_active' => false])->save();
    $page($this->owner)->assertInertia(fn (Assert $props) => $props->where('logins.parents.0.login.state', 'disabled'));

    $this->madrasa->users()->detach($this->parent->id);
    $page(member($this->madrasa, Tenant::ROLE_BRANCH_ADMIN, $this->north))->assertInertia(fn (Assert $props) => $props
        ->where('logins.parents.0.login.state', 'no_access')
        ->where('logins.exactEmailOnly', true));

    // An accountant reads a shorter page without account details, and a teacher does not open it.
    $page(member($this->madrasa, Tenant::ROLE_ACCOUNTANT))->assertInertia(fn (Assert $props) => $props
        ->component('admin/student-readonly-profile')->missing('logins'));
    openAs(member($this->madrasa, Tenant::ROLE_STAFF), $this->madrasa)->get(route('admin.students.show', $this->student))->assertForbidden();
});

test('a madrasa cannot switch off a parent login that another madrasa also uses', function () {
    $this->father->update(['user_id' => $this->parent->id]);
    $switch = fn (string $action) => openAs($this->owner, $this->madrasa)
        ->post(route('admin.students.account', $this->student), ['account' => 'parent', 'action' => $action])->assertRedirect();

    $switch('disable');
    expect($this->parent->fresh()->is_active)->toBeFalse();
    $switch('enable');
    expect($this->parent->fresh()->is_active)->toBeTrue();

    $this->other->users()->attach($this->parent->id, ['role' => Tenant::ROLE_PARENT]);
    $switch('disable');
    expect($this->parent->fresh()->is_active)->toBeTrue();
});

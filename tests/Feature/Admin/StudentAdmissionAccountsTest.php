<?php

use App\Mail\PortalLoginReady;
use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PasswordSetupLink;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Inertia\Support\SessionKey;
use Inertia\Testing\AssertableInertia as Assert;

function admissionPortalTenant(User $admin): Tenant
{
    $tenant = Tenant::create(['name' => 'Admission Portal Madrasa']);
    $tenant->users()->attach($admin->id, ['role' => Tenant::ROLE_OWNER]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    return $tenant;
}

function portalAdmissionPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Amina Student',
        'father_name' => 'Parent Name',
        'gender' => 'female',
        'status' => 'active',
        'email' => 'amina.student@example.test',
        'guardian_name' => 'Parent Name',
        'guardian_relationship' => 'Father',
        'guardian_email' => 'parent@example.test',
        'guardian_phone' => '03001234567',
    ], $overrides);
}

test('admission can atomically create student and parent logins with linked guardian records', function () {
    $admin = User::factory()->create();
    $tenant = admissionPortalTenant($admin);
    Mail::fake();

    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])->post(route('admin.students.store'), portalAdmissionPayload([
        'create_student_account' => '1',
        'create_parent_account' => '1',
    ]))->assertRedirect()->assertSessionHasNoErrors();

    $student = Student::query()->with('user')->firstOrFail();
    $parent = User::query()->where('email', 'parent@example.test')->firstOrFail();

    expect($student->user)->not->toBeNull()
        ->and($student->user->must_change_password)->toBeTrue()
        ->and($student->user->is_active)->toBeTrue()
        ->and(Hash::check('password', $student->user->password))->toBeFalse()
        ->and($parent->is_parent_account)->toBeTrue()
        ->and($parent->must_change_password)->toBeTrue()
        ->and($student->guardians()->where('user_id', $parent->id)->exists())->toBeTrue()
        ->and($tenant->users()->whereKey($student->user_id)->firstOrFail()->pivot->role)->toBe(Tenant::ROLE_STUDENT)
        ->and($tenant->users()->whereKey($parent->id)->firstOrFail()->pivot->role)->toBe(Tenant::ROLE_PARENT);

    Mail::assertSent(PortalLoginReady::class, 2);
});

test('existing parent account can be linked to more than one child without duplication', function () {
    $admin = User::factory()->create();
    $tenant = admissionPortalTenant($admin);
    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])->post(route('admin.students.store'), portalAdmissionPayload(['create_parent_account' => '1']))->assertSessionHasNoErrors();
    $parent = User::query()->where('email', 'parent@example.test')->firstOrFail();

    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])->post(route('admin.students.store'), portalAdmissionPayload(['name' => 'Second Student']))->assertSessionHasNoErrors();

    expect(User::query()->where('email', 'parent@example.test')->count())->toBe(1)
        ->and(StudentGuardian::query()->where('user_id', $parent->id)->count())->toBe(2);
});

test('parent dashboard shows only linked children and refuses another family child', function () {
    $admin = User::factory()->create();
    $tenant = admissionPortalTenant($admin);
    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])->post(route('admin.students.store'), portalAdmissionPayload(['create_parent_account' => '1']))->assertSessionHasNoErrors();
    $parent = User::query()->where('email', 'parent@example.test')->firstOrFail();
    $parent->forceFill(['must_change_password' => false])->save();
    $ownChild = Student::query()->firstOrFail();
    $otherParent = User::factory()->create();
    $otherParent->forceFill(['is_parent_account' => true])->save();
    $otherChild = Student::create(['name' => 'Other Family Student', 'gender' => 'male', 'status' => 'active']);
    StudentGuardian::create(['student_id' => $otherChild->id, 'user_id' => $otherParent->id, 'name' => 'Other Parent', 'relationship' => 'Father']);
    $parent->setRelation('tenants', new Collection([$tenant]));

    $this->actingAs($parent)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('parent.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('parent/dashboard')->has('children', 1)->where('children.0.id', $ownChild->id));

    $this->actingAs($parent)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('parent.children.show', $otherChild))
        ->assertNotFound();
});

test('first login is routed to password change and disabled users cannot authenticate', function () {
    $admin = User::factory()->create();
    $tenant = admissionPortalTenant($admin);
    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])->post(route('admin.students.store'), portalAdmissionPayload(['create_parent_account' => '1']))->assertSessionHasNoErrors();
    $parent = User::query()->where('email', 'parent@example.test')->firstOrFail();
    $parent->forceFill(['password' => 'KnownTemporaryPassword123!', 'must_change_password' => true])->save();

    $this->actingAs($parent)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('parent.dashboard'))
        ->assertRedirect(route('security.edit'));

    $parent->forceFill(['is_active' => false, 'must_change_password' => false])->save();
    auth()->logout();
    $this->post(route('login'), ['email' => $parent->email, 'password' => 'KnownTemporaryPassword123!'])
        ->assertSessionHasErrors('email');
});

test('a new login gets a one-time link instead of a password', function () {
    $admin = User::factory()->create();
    $tenant = admissionPortalTenant($admin);
    Mail::fake();
    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])->post(route('admin.students.store'), portalAdmissionPayload(['create_parent_account' => '1']))->assertSessionHasNoErrors();
    $parent = User::query()->where('email', 'parent@example.test')->sole();
    $link = null;
    Mail::assertSent(PortalLoginReady::class, function (PortalLoginReady $mail) use (&$link): bool {
        $link = $mail->link;

        return $mail->hasTo('parent@example.test') && ! str_contains(strtolower($mail->render()), 'temporary password');
    });
    auth()->logout();
    $this->flushSession();

    // A changed link shows nothing about the account.
    $this->get(str_replace('password-setup/'.$parent->id, 'password-setup/'.$admin->id, $link))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('auth/set-password')->where('email', null)->where('action', null));
    $new = ['password' => 'Strong!Pass123', 'password_confirmation' => 'Strong!Pass123'];
    $this->get($link)->assertInertia(fn (Assert $page) => $page->where('email', 'parent@example.test'));
    $this->post($link, ['password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
    $this->post($link, $new)->assertRedirect(route('login'));
    expect(Hash::check('Strong!Pass123', $parent->fresh()->password))->toBeTrue()
        ->and($parent->fresh()->must_change_password)->toBeFalse();

    $this->post($link, ['password' => 'Second!Pass123', 'password_confirmation' => 'Second!Pass123'])->assertSessionHasErrors('password');
    $this->get($link)->assertInertia(fn (Assert $page) => $page->where('action', null));
});

test('a setup link stops working after seven days', function () {
    $user = User::factory()->create();
    $user->forceFill(['must_change_password' => true])->save();
    $link = app(PasswordSetupLink::class)->for($user);

    $this->travel(8)->days();
    $this->get($link)->assertInertia(fn (Assert $page) => $page->where('action', null));
});

test('the office gets a new link only while the holder has no password of their own', function () {
    $admin = User::factory()->create();
    $tenant = admissionPortalTenant($admin);
    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])->post(route('admin.students.store'), portalAdmissionPayload(['create_parent_account' => '1']))->assertSessionHasNoErrors();
    $parent = User::query()->where('email', 'parent@example.test')->sole();
    $url = route('admin.students.account', Student::query()->sole());
    $link = fn () => session(SessionKey::FLASH_DATA)['admissionAccountSetupSent']['accounts'][0]['link'];

    $this->post($url, ['account' => 'parent', 'action' => 'reset'])->assertSessionHasNoErrors();
    expect($link())->toContain('/password-setup/');

    // Also used by another madrasa: this office must not be able to take it over.
    $other = Tenant::create(['name' => 'Another Madrasa']);
    $other->users()->attach($parent->id, ['role' => Tenant::ROLE_PARENT]);
    $this->post($url, ['account' => 'parent', 'action' => 'reset']);
    expect($link())->toBeNull();

    $other->users()->detach($parent->id);
    $parent->forceFill(['must_change_password' => false])->save();
    $this->post($url, ['account' => 'parent', 'action' => 'reset']);
    expect($link())->toBeNull();
});

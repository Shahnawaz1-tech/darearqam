<?php

use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\Tenant;
use App\Models\TenantInvitation;
use App\Models\User;
use App\Notifications\MadrasaInvitationNotification;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/** @return array{0: Tenant, 1: User} */
function invitingSchool(string $name = 'Inviting School'): array
{
    $tenant = Tenant::create(['name' => $name]);
    $owner = User::factory()->create();
    $tenant->users()->attach($owner->id, ['role' => Tenant::ROLE_OWNER]);

    return [$tenant, $owner];
}

function sendInvitation(User $owner, Tenant $tenant, User $invitee, string $role = Tenant::ROLE_STAFF): TenantInvitation
{
    test()->actingAs($owner)->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('tenants.members.store', $tenant), ['email' => $invitee->email, 'role' => $role])
        ->assertSessionHasNoErrors();

    return TenantInvitation::query()->where('tenant_id', $tenant->id)->where('email', mb_strtolower($invitee->email))->sole();
}

test('adding an existing account only invites it', function () {
    Notification::fake();
    [$tenant, $owner] = invitingSchool();
    $invitee = User::factory()->create();

    sendInvitation($owner, $tenant, $invitee);

    expect($tenant->users()->whereKey($invitee->id)->exists())->toBeFalse();
    Notification::assertSentTo($invitee, MadrasaInvitationNotification::class);
});

test('the invitee sees the invitation and joins by accepting it once', function () {
    [$tenant, $owner] = invitingSchool();
    $invitee = User::factory()->create();
    $invitation = sendInvitation($owner, $tenant, $invitee);

    $this->actingAs($invitee)->get(route('invitations.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('invitations')
            ->has('invitations', 1)
            ->where('invitations.0.madrasa', 'Inviting School')
            ->where('pendingInvitations', 1));

    $this->actingAs($invitee)->post(route('invitations.accept', $invitation))->assertRedirect(route('dashboard'));

    $this->assertDatabaseHas('tenant_user', ['tenant_id' => $tenant->id, 'user_id' => $invitee->id, 'role' => Tenant::ROLE_STAFF]);
    $this->actingAs($invitee)->post(route('invitations.accept', $invitation))->assertNotFound();
});

test('declined, expired and cancelled invitations cannot be accepted', function () {
    [$tenant, $owner] = invitingSchool();
    $invitee = User::factory()->create();

    $invitation = sendInvitation($owner, $tenant, $invitee);
    $this->actingAs($invitee)->post(route('invitations.decline', $invitation))->assertRedirect();
    $this->actingAs($invitee)->post(route('invitations.accept', $invitation))->assertNotFound();

    $invitation = sendInvitation($owner, $tenant, $invitee);
    $this->travel(8)->days();
    $this->actingAs($invitee)->post(route('invitations.accept', $invitation))->assertNotFound();
    $this->travelBack();

    $invitation = sendInvitation($owner, $tenant, $invitee);
    $this->actingAs($owner)->withSession(['current_tenant_id' => $tenant->id])
        ->delete(route('admin.invitations.destroy', $invitation))->assertRedirect();
    $this->actingAs($invitee)->post(route('invitations.accept', $invitation->id))->assertNotFound();

    expect($tenant->users()->whereKey($invitee->id)->exists())->toBeFalse();
});

test('nobody else can accept or decline an invitation', function () {
    [$tenant, $owner] = invitingSchool();
    $invitation = sendInvitation($owner, $tenant, User::factory()->create());
    $stranger = User::factory()->create();

    $this->actingAs($stranger)->post(route('invitations.accept', $invitation))->assertNotFound();
    $this->actingAs($stranger)->post(route('invitations.decline', $invitation))->assertNotFound();
    $this->actingAs($owner)->post(route('invitations.accept', $invitation))->assertNotFound();

    expect($tenant->users()->whereKey($stranger->id)->exists())->toBeFalse();
});

test('another madrasa cannot cancel an invitation', function () {
    [$tenant, $owner] = invitingSchool();
    [$other, $otherOwner] = invitingSchool('Other School');
    $invitation = sendInvitation($owner, $tenant, User::factory()->create());

    $this->actingAs($otherOwner)->withSession(['current_tenant_id' => $other->id])
        ->delete(route('admin.invitations.destroy', $invitation))->assertNotFound();

    expect(TenantInvitation::query()->whereKey($invitation->id)->exists())->toBeTrue();
});

test('admitting a child of an existing parent from elsewhere waits for the parents consent', function () {
    [$tenant, $owner] = invitingSchool();
    $parent = User::factory()->create(['email' => 'parent@example.test']);
    $parent->forceFill(['is_parent_account' => true])->save();
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    $this->actingAs($owner)->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.students.store'), [
            'name' => 'Amina Student', 'father_name' => 'Parent Name', 'gender' => 'female', 'status' => 'active',
            'guardian_name' => 'Parent Name', 'guardian_relationship' => 'Father',
            'guardian_email' => 'parent@example.test', 'guardian_phone' => '03001234567',
        ])->assertSessionHasNoErrors();

    expect($tenant->users()->whereKey($parent->id)->exists())->toBeFalse()
        ->and(StudentGuardian::query()->sole()->user_id)->toBeNull();

    $invitation = TenantInvitation::query()->where('email', 'parent@example.test')->sole();
    $this->actingAs($parent)->post(route('invitations.accept', $invitation))->assertRedirect(route('dashboard'));

    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
    expect(StudentGuardian::query()->sole()->user_id)->toBe($parent->id)
        ->and($tenant->users()->whereKey($parent->id)->sole()->pivot->role)->toBe(Tenant::ROLE_PARENT)
        ->and(Student::query()->count())->toBe(1);
});

test('signing in with a pending invitation opens the invitations page', function () {
    [$tenant, $owner] = invitingSchool();
    $invitee = User::factory()->create();
    sendInvitation($owner, $tenant, $invitee);
    auth()->logout();

    $this->post(route('login'), ['email' => $invitee->email, 'password' => 'password'])
        ->assertRedirect(route('invitations.index'));
});

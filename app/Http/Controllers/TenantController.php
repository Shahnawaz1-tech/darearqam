<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\User;
use App\Services\MadrasaLifecycle;
use App\Services\TenantInvitations;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TenantController extends Controller
{
    public function store(
        Request $request,
        TenantContext $tenantContext,
        MadrasaLifecycle $lifecycle,
    ): RedirectResponse {
        $currentTenant = $tenantContext->current();

        abort_if(
            $currentTenant !== null
                && ! in_array($currentTenant->pivot->role, [
                    Tenant::ROLE_OWNER,
                    Tenant::ROLE_ADMIN,
                ], true),
            403,
        );

        $user = $this->authenticatedUser($request);
        abort_if($user->is_parent_account, 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'city' => ['nullable', 'string', 'max:100'],
        ]);

        // Opens only after the platform owner approves it.
        $lifecycle->apply($user, [
            'name' => $validated['name'],
            'city' => $validated['city'] ?? null,
            'contact_phone' => $user->phone,
            'contact_email' => $user->email,
        ]);

        return to_route('dashboard')->with('success', __('Your application is sent. You will be told when it is approved.'));
    }

    public function switchTenant(Request $request, Tenant $tenant, TenantContext $tenantContext): RedirectResponse
    {
        abort_unless(
            $tenantContext->tenants()->contains(fn (Tenant $mine): bool => $mine->is($tenant)),
            404,
        );

        $request->session()->put('current_tenant_id', $tenant->id);

        return to_route('dashboard');
    }

    public function storeMember(Request $request, Tenant $tenant, TenantInvitations $invitations): RedirectResponse
    {
        $owner = $this->authorizeTenantOwner($request, $tenant);
        $validated = $request->validate([
            'email' => ['required', 'email', Rule::exists(User::class, 'email')],
            'role' => ['required', Rule::in([
                Tenant::ROLE_ADMIN,
                Tenant::ROLE_STAFF,
                Tenant::ROLE_STUDENT,
                Tenant::ROLE_PARENT,
                Tenant::ROLE_COMPUTER_OPERATOR,
            ])],
        ]);

        $member = User::query()->where('email', $validated['email'])->firstOrFail();

        if ($tenant->users()->whereKey($member->getKey())->exists()) {
            throw ValidationException::withMessages([
                'email' => __('This account is already a member of this Madrasa.'),
            ]);
        }

        $invitations->invite($tenant, $member, $validated['role'], $owner);

        return to_route('dashboard')->with('success', __('Invitation sent. The account joins when its owner accepts.'));
    }

    public function updateMember(Request $request, Tenant $tenant, User $user): RedirectResponse
    {
        $this->authorizeTenantOwner($request, $tenant);
        $member = $tenant->users()->whereKey($user->getKey())->firstOrFail();
        $validated = $request->validate([
            'role' => ['required', Rule::in([
                Tenant::ROLE_OWNER,
                Tenant::ROLE_ADMIN,
                Tenant::ROLE_MEMBER,
                Tenant::ROLE_STAFF,
                Tenant::ROLE_STUDENT,
                Tenant::ROLE_PARENT,
                Tenant::ROLE_COMPUTER_OPERATOR,
            ])],
        ]);

        if ($validated['role'] === Tenant::ROLE_OWNER) {
            DB::transaction(function () use ($tenant, $member): void {
                Tenant::query()->whereKey($tenant->getKey())->lockForUpdate()->firstOrFail();

                $owners = $tenant->users()
                    ->wherePivot('role', Tenant::ROLE_OWNER)
                    ->get(['users.id']);

                foreach ($owners as $owner) {
                    if ($owner->isNot($member)) {
                        $tenant->users()->updateExistingPivot(
                            $owner->getKey(),
                            ['role' => Tenant::ROLE_ADMIN],
                        );
                    }
                }

                $tenant->users()->updateExistingPivot(
                    $member->getKey(),
                    ['role' => Tenant::ROLE_OWNER],
                );
            });
        } elseif (
            $member->pivot->role === Tenant::ROLE_OWNER
            && $tenant->users()->wherePivot('role', Tenant::ROLE_OWNER)->count() === 1
        ) {
            throw ValidationException::withMessages([
                'role' => __('Transfer ownership before changing the only owner.'),
            ]);
        } else {
            // In one step with the count of the plan's staff logins.
            DB::transaction(fn (): int => $tenant->users()->updateExistingPivot(
                $member->getKey(),
                ['role' => $validated['role']],
            ));
        }

        return to_route('dashboard');
    }

    public function destroyMember(Request $request, Tenant $tenant, User $user): RedirectResponse
    {
        $this->authorizeTenantOwner($request, $tenant);
        $member = $tenant->users()->whereKey($user->getKey())->firstOrFail();

        if ($member->pivot->role === Tenant::ROLE_OWNER) {
            throw ValidationException::withMessages([
                'member' => __('Transfer ownership before removing an owner.'),
            ]);
        }

        $tenant->users()->detach($member->getKey());

        return to_route('dashboard');
    }

    private function authenticatedUser(Request $request): User
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        return $user;
    }

    private function authorizeTenantOwner(Request $request, Tenant $tenant): User
    {
        $user = $this->authenticatedUser($request);
        // The madrasa in the address may not be the current one, so its own status is checked here.
        $membership = app(TenantContext::class)->tenants()->first(fn (Tenant $mine): bool => $mine->is($tenant));

        abort_if($membership === null, 404);
        abort_unless($membership->pivot->role === Tenant::ROLE_OWNER && $membership->isWritable(), 403);

        return $user;
    }
}

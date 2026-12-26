<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Models\PlatformAuditLog;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ProfilePhoto;
use App\Tenancy\TenantContext;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request, TenantContext $tenantContext): Response
    {
        $user = $request->user();
        $tenant = $tenantContext->current();

        return Inertia::render('settings/profile', [
            'mustVerifyEmail' => $user instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
            'isLastPlatformAdmin' => $this->isLastPlatformAdmin($user),
            'tenant' => $tenant ? [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'role' => $tenant->pivot?->role ?? 'admin',
            ] : null,
            'userData' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'avatar' => $user->avatar,
                'is_parent_account' => $user->is_parent_account,
                'email_verified_at' => $user->email_verified_at?->format('d M Y'),
                'created_at' => $user->created_at?->translatedFormat('F Y') ?? __('Recent'),
                'is_platform_admin' => $user->isPlatformAdmin(),
                'platform_role' => $user->platformRole()?->value,
                'is_madrasa_admin' => $user->isMadrasaAdmin(),
            ],
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request, ProfilePhoto $photo): RedirectResponse
    {
        $user = $request->user();

        if ($request->hasFile('avatar')) {
            $photo->replace($user, $request->file('avatar'), 'avatar');
        } elseif ($request->boolean('remove_avatar')) {
            $photo->remove($user);
        }

        $request->saveDetails();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('profile.edit');
    }

    /**
     * Delete the user's profile.
     */
    public function destroy(ProfileDeleteRequest $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->tenants()->wherePivot('role', Tenant::ROLE_OWNER)->exists()) {
            return back()->withErrors([
                'tenant' => __('Transfer ownership of each Madrasa before deleting your account.'),
            ]);
        }

        DB::transaction(function () use ($user): void {
            if ($user->isPlatformAdmin()) {
                // Locked, so two administrators cannot both leave at the same moment.
                User::query()->where('is_platform_admin', true)->lockForUpdate()->get(['id']);

                if ($this->isLastPlatformAdmin($user)) {
                    throw ValidationException::withMessages([
                        'tenant' => __('You are the only platform administrator. Without you nobody could manage the madrasas, so add another one before deleting this account.'),
                    ]);
                }

                PlatformAuditLog::record(null, 'owner_removed', "Account {$user->id}, deleted by its holder");
            } elseif ($user->platformRole() !== null) {
                PlatformAuditLog::record(null, 'staff_removed', "Account {$user->id}, deleted by its holder");
            }

            $user->delete();
        });

        // Deleting comes first: a refusal must leave the person signed in.
        Auth::guard('web')->logoutCurrentDevice();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }

    /** Whether the platform would have no administrator left who can sign in. */
    private function isLastPlatformAdmin(User $user): bool
    {
        return $user->isPlatformAdmin()
            && ! User::query()->where('is_platform_admin', true)->where('is_active', true)->whereKeyNot($user->id)->exists();
    }
}

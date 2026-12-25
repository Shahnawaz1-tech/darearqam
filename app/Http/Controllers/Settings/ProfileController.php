<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Models\Tenant;
use App\Services\ProfilePhoto;
use App\Tenancy\TenantContext;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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
                'is_verified' => $user->email_verified_at !== null,
                'email_verified_at' => $user->email_verified_at?->format('d M Y'),
                'created_at' => $user->created_at?->translatedFormat('F Y') ?? __('Recent'),
                'two_factor_enabled' => ! is_null($user->two_factor_secret),
                'is_platform_admin' => $user->isPlatformAdmin(),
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

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}

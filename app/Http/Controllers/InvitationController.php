<?php

namespace App\Http\Controllers;

use App\Models\TenantInvitation;
use App\Services\TenantInvitations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InvitationController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('invitations', [
            'invitations' => TenantInvitation::query()->forUser($request->user())->pending()
                ->with('tenant:id,name')->latest('id')->get()
                ->map(fn (TenantInvitation $invitation): array => [
                    'id' => $invitation->id,
                    'madrasa' => $invitation->tenant->name,
                    'role' => $invitation->role,
                    'expires_at' => $invitation->expires_at->toDateString(),
                ]),
        ]);
    }

    public function accept(Request $request, TenantInvitation $invitation, TenantInvitations $invitations): RedirectResponse
    {
        $invitations->accept($invitation, $request->user());
        $request->session()->put('current_tenant_id', $invitation->tenant_id);

        return to_route('dashboard');
    }

    public function decline(Request $request, TenantInvitation $invitation): RedirectResponse
    {
        TenantInvitation::query()->forUser($request->user())->pending()
            ->findOrFail($invitation->id)
            ->update(['declined_at' => now()]);

        return to_route('invitations.index');
    }
}

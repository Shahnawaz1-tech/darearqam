<?php

namespace App\Services;

use App\Models\Tenant;
use App\Models\TenantInvitation;
use App\Models\User;
use App\Notifications\MadrasaInvitationNotification;
use App\Support\Homepage\PublicTenant;
use Illuminate\Support\Facades\DB;
use Throwable;

/** An existing account joins a madrasa only when its owner accepts. */
class TenantInvitations
{
    public function invite(Tenant $tenant, User $invitee, string $role, User $invitedBy): TenantInvitation
    {
        $invitation = TenantInvitation::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'email' => mb_strtolower($invitee->email)],
            [
                'role' => $role,
                'invited_by' => $invitedBy->id,
                'expires_at' => now()->addDays(TenantInvitation::VALID_DAYS),
                'accepted_at' => null,
                'declined_at' => null,
            ],
        );

        try {
            $invitee->notify(new MadrasaInvitationNotification($tenant->name));
        } catch (Throwable $exception) {
            // The invitation is also listed in the application after sign-in.
            report($exception);
        }

        return $invitation;
    }

    public function accept(TenantInvitation $invitation, User $user): void
    {
        $madrasa = $invitation->tenant()->firstOrFail();

        // Whoever accepts may be working in another madrasa at this moment.
        PublicTenant::run($madrasa, fn () => DB::transaction(function () use ($invitation, $user): void {
            $invitation = TenantInvitation::query()->forUser($user)->pending()
                ->lockForUpdate()->findOrFail($invitation->id);
            $tenant = $invitation->tenant()->firstOrFail();

            if (! $tenant->users()->whereKey($user->id)->exists()) {
                $tenant->users()->attach($user->id, ['role' => $invitation->role]);

                if ($invitation->role === Tenant::ROLE_PARENT && $user->is_parent_account) {
                    // Guardian records entered at admission wait for this consent.
                    DB::table('student_guardians')
                        ->where('tenant_id', $tenant->id)
                        ->whereNull('user_id')
                        ->whereRaw('LOWER(email) = ?', [$invitation->email])
                        ->update(['user_id' => $user->id, 'updated_at' => now()]);
                }
            }

            $invitation->update(['accepted_at' => now()]);
        }));
    }
}

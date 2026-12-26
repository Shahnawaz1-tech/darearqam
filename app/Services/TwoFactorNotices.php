<?php

namespace App\Services;

use App\Models\PlatformAuditLog;
use App\Models\User;
use App\Notifications\TwoFactorChangedNotification;
use Illuminate\Support\Facades\Auth;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Throwable;

/**
 * Tells the holder of an account when two-factor sign-in is switched on or off,
 * so someone else cannot do it unseen. For the platform's people it is logged too.
 */
class TwoFactorNotices
{
    public function switchedOn(TwoFactorAuthenticationConfirmed $event): void
    {
        $this->note($event->user, true);
    }

    public function switchedOff(TwoFactorAuthenticationDisabled $event): void
    {
        // Giving up before the first code is not switching anything off.
        if ($event->user->wasChanged('two_factor_confirmed_at')) {
            $this->note($event->user, false);
        }
    }

    private function note(User $user, bool $on): void
    {
        if ($user->platformRole() !== null) {
            $actor = Auth::user();
            PlatformAuditLog::record($actor instanceof User ? $actor : null, $on ? 'two_factor_on' : 'two_factor_off', $user->email);
        }

        try {
            $user->notify(new TwoFactorChangedNotification($on));
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}

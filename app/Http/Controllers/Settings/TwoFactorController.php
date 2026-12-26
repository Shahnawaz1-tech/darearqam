<?php

namespace App\Http\Controllers\Settings;

use App\Enums\PlatformRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The page to set up two-factor sign-in. Fortify's own routes do the work; the
 * secret and the recovery codes are fetched from them, never sent with the page,
 * so they do not stay in the browser's history.
 */
class TwoFactorController extends Controller
{
    public function __invoke(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $role = $user->platformRole();

        return Inertia::render('settings/two-factor', [
            'enabled' => $user->hasEnabledTwoFactorAuthentication(),
            // A secret was made, but no code from the phone has proved it yet.
            'started' => $user->two_factor_secret !== null && $user->two_factor_confirmed_at === null,
            // Platform staff cannot work without it.
            'needed' => $role !== null && $role !== PlatformRole::Owner,
            'platform' => $role !== null,
        ]);
    }
}

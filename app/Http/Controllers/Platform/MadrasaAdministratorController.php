<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\AdministratorRequest;
use App\Models\PlatformAuditLog;
use App\Models\Tenant;
use App\Models\User;
use App\Services\MadrasaRegistration;
use App\Services\PasswordSetupLink;
use App\Support\AccountProtection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** The person who runs a madrasa: added when there is none, and their first sign-in. */
class MadrasaAdministratorController extends Controller
{
    public function store(AdministratorRequest $request, Tenant $tenant, MadrasaRegistration $registration, PasswordSetupLink $links): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validated();
        $added = $registration->addAdministrator($tenant, $actor, AdministratorRequest::person($data));

        return back()->with('success', self::announce($tenant, $added, isset($data['admin_password']), $links));
    }

    /** A new link for someone who has not chosen a password yet, for example because the first one expired. */
    public function link(Request $request, Tenant $tenant, User $user, PasswordSetupLink $links): RedirectResponse
    {
        abort_if($tenant->status === Tenant::STATUS_DELETED, 404);
        abort_unless($tenant->users()->whereKey($user->id)->wherePivot('role', Tenant::ROLE_OWNER)->exists(), 404);
        abort_unless(self::canGetLink($user, $tenant), 403);

        Inertia::flash('admissionAccountSetupSent', ['madrasa' => $tenant->name, 'accounts' => [$links->send($user, $tenant->name)]]);
        /** @var User $actor */
        $actor = $request->user();
        PlatformAuditLog::record($actor, 'admin_link_made', $user->email, [], $tenant);

        return back();
    }

    /** Whoever has a password of their own, or belongs elsewhere too, resets it from their own mailbox. */
    public static function canGetLink(User $user, Tenant $madrasa): bool
    {
        return $user->must_change_password && $user->is_active
            && $user->platformRole() === null && ! AccountProtection::isShared($user, $madrasa);
    }

    /**
     * Says what happened with the administrator, and passes on the link to choose a password.
     *
     * @param  array{administrator: User, invited: bool}  $added
     */
    public static function announce(Tenant $madrasa, array $added, bool $hasPassword, PasswordSetupLink $links): string
    {
        if ($added['invited']) {
            return __('This email already has an account, so an invitation was sent. The person becomes the owner after accepting it.');
        }
        if ($hasPassword) {
            return __('The administrator can sign in with the first password you chose, and must change it then.');
        }

        Inertia::flash('admissionAccountSetupSent', ['madrasa' => $madrasa->name, 'accounts' => [$links->send($added['administrator'], $madrasa->name)]]);

        return __('The administrator’s login is ready.');
    }
}

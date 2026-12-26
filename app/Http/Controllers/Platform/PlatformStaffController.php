<?php

namespace App\Http\Controllers\Platform;

use App\Enums\PlatformRole;
use App\Http\Controllers\Controller;
use App\Models\PlatformAuditLog;
use App\Models\User;
use App\Services\PasswordSetupLink;
use App\Services\PlatformStaff;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;

/**
 * Who may open the platform. Only the owner comes here, and every change asks
 * for the password again and for the owner's own two-factor sign-in.
 */
class PlatformStaffController extends Controller
{
    public function index(Request $request): Response
    {
        $people = User::query()
            ->where(fn ($query) => $query->where('is_platform_admin', true)->orWhereIn('platform_role', array_column(PlatformRole::STAFF, 'value')))
            ->orderByDesc('is_platform_admin')->orderBy('name')->orderBy('id')->get();

        return Inertia::render('platform/staff', [
            'people' => $people->map(fn (User $person): array => [
                'id' => $person->id,
                'name' => $person->name,
                'email' => $person->email,
                'role' => $person->platformRole()?->value,
                'self' => $person->is($request->user()),
                'active' => (bool) $person->is_active,
                'twoFactor' => $person->hasEnabledTwoFactorAuthentication(),
                // Has not chosen a password yet, so a new link can be made here.
                'waiting' => self::canGetLink($person),
            ]),
            'roles' => array_column(PlatformRole::STAFF, 'value'),
            'ready' => $request->user()?->hasEnabledTwoFactorAuthentication() === true,
        ]);
    }

    public function store(Request $request, PlatformStaff $staff, PasswordSetupLink $links): RedirectResponse
    {
        $actor = $this->owner($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'role' => $this->roleRule(),
        ]);
        $added = $staff->add($actor, PlatformRole::from($data['role']), $data['name'], $data['email']);

        if (! $added['created']) {
            return back()->with('success', __('This email already has an account. It keeps its password and can now open the platform.'));
        }
        $this->sendLink($added['person'], $links);

        return back()->with('success', __('The login is ready.'));
    }

    public function update(Request $request, User $user, PlatformStaff $staff): RedirectResponse
    {
        $actor = $this->owner($request);
        $data = $request->validate(['role' => $this->roleRule()]);
        $staff->changeRole($user, $actor, PlatformRole::from($data['role']));

        return back()->with('success', __('The role is changed.'));
    }

    public function destroy(Request $request, User $user, PlatformStaff $staff): RedirectResponse
    {
        $staff->remove($user, $this->owner($request));

        return back()->with('success', __(':name can no longer open the platform.', ['name' => $user->name]));
    }

    /** A new link for someone who has not chosen a password yet. */
    public function link(Request $request, User $user, PasswordSetupLink $links): RedirectResponse
    {
        $actor = $this->owner($request);
        abort_unless(self::canGetLink($user), 403);
        $this->sendLink($user, $links);
        PlatformAuditLog::record($actor, 'staff_link_made', $user->email);

        return back();
    }

    /** For someone who lost both the phone and the recovery codes. They set it up again before they can go on. */
    public function twoFactor(Request $request, User $user, DisableTwoFactorAuthentication $disable): RedirectResponse
    {
        $this->owner($request);
        abort_unless(in_array($user->platformRole(), PlatformRole::STAFF, true), 403);
        $disable($user);

        return back()->with('success', __('Two-factor sign-in is off for :name until it is set up again.', ['name' => $user->name]));
    }

    private static function canGetLink(User $person): bool
    {
        return $person->must_change_password && $person->is_active
            && in_array($person->platformRole(), PlatformRole::STAFF, true) && ! $person->tenants()->exists();
    }

    private function sendLink(User $person, PasswordSetupLink $links): void
    {
        $platform = __('Madrasa Management');
        Inertia::flash('admissionAccountSetupSent', ['person' => $person->name, 'accounts' => [$links->send($person, $platform)]]);
    }

    /** @return list<mixed> */
    private function roleRule(): array
    {
        return ['required', Rule::in(array_column(PlatformRole::STAFF, 'value'))];
    }

    private function owner(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->platformRole() === PlatformRole::Owner, 403);

        if (! $user->hasEnabledTwoFactorAuthentication()) {
            throw ValidationException::withMessages(['password' => __('Switch on two-factor sign-in for your own account first.')]);
        }
        $request->validate(['password' => ['required', 'string', 'current_password']]);

        return $user;
    }
}

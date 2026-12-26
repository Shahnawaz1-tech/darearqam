<?php

namespace App\Services;

use App\Enums\PlatformRole;
use App\Models\PlatformAuditLog;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The people who help the owner run the platform. Only this class gives or takes
 * their role, and every step is written to the platform's log. An owner is never
 * made or changed here.
 */
class PlatformStaff
{
    /**
     * A new email gets an account. Someone who already has one keeps their
     * password and only gets the role.
     *
     * @return array{person: User, created: bool}
     */
    public function add(User $actor, PlatformRole $role, string $name, string $email): array
    {
        $email = mb_strtolower(trim($email));

        return DB::transaction(function () use ($actor, $role, $name, $email): array {
            $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->lockForUpdate()->first();
            $created = $user === null;

            if ($user === null) {
                $user = new User(['name' => $name, 'email' => $email, 'password' => Str::password(32)]);
                $user->forceFill([
                    'email_verified_at' => now(),
                    'is_active' => true,
                    'must_change_password' => true,
                    'registration_status' => 'approved',
                    'approved_by' => $actor->id,
                    'approved_at' => now(),
                ]);
            } else {
                $this->refuseUnfit($user);
            }

            $user->forceFill(['platform_role' => $role->value])->save();
            PlatformAuditLog::record($actor, 'staff_added', $email, ['platform_role' => [null, $role->value]]);

            return ['person' => $user, 'created' => $created];
        });
    }

    public function changeRole(User $person, User $actor, PlatformRole $role): void
    {
        DB::transaction(function () use ($person, $actor, $role): void {
            $person = $this->lock($person);
            $before = $person->platformRole();

            if ($before !== $role) {
                $person->forceFill(['platform_role' => $role->value])->save();
                PlatformAuditLog::record($actor, 'staff_role_changed', $person->email, ['platform_role' => [$before?->value, $role->value]]);
            }
        });
    }

    /** Takes the role away. The account stays: it may belong to a madrasa too. */
    public function remove(User $person, User $actor): void
    {
        DB::transaction(function () use ($person, $actor): void {
            $person = $this->lock($person);
            PlatformAuditLog::record($actor, 'staff_removed', $person->email, ['platform_role' => [$person->platformRole()?->value, null]]);
            $person->forceFill(['platform_role' => null])->save();
        });
    }

    private function lock(User $person): User
    {
        $fresh = User::query()->whereKey($person->id)->lockForUpdate()->firstOrFail();

        if (! in_array($fresh->platformRole(), PlatformRole::STAFF, true)) {
            throw ValidationException::withMessages(['person' => __('This person does not work on the platform any more.')]);
        }

        return $fresh;
    }

    private function refuseUnfit(User $user): void
    {
        $refusal = match (true) {
            $user->platformRole() !== null => __('This person already works on the platform.'),
            $user->is_parent_account || $user->tenants()->wherePivotIn('role', [Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT])->exists() => __('This email belongs to a student’s or parent’s login. Use another email.'),
            ! $user->is_active || in_array($user->registration_status, ['pending', 'rejected', 'suspended'], true) => __('The account with this email cannot sign in at the moment. Use another email.'),
            default => null,
        };

        if ($refusal !== null) {
            throw ValidationException::withMessages(['email' => $refusal]);
        }
    }
}

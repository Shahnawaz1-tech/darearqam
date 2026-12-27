<?php

namespace App\Services;

use App\Models\PlatformAuditLog;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\PlatformDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * What the platform owner writes down about a madrasa: its details, and the
 * person who runs it. MadrasaLifecycle decides whether it is open.
 */
class MadrasaRegistration
{
    /** The details that can be written and changed. The log keeps both values. */
    public const DETAILS = [
        'name', 'registration_number', 'contact_email', 'contact_phone', 'whatsapp', 'country', 'city', 'address', 'slug',
    ];

    public function __construct(
        private readonly AdmissionCatalogDefaults $catalogDefaults,
        private readonly TenantInvitations $invitations,
        private readonly MadrasaLogo $logos,
        private readonly MadrasaSubscriptions $subscriptions,
        private readonly MadrasaMove $databases,
    ) {}

    /**
     * All of it is saved, or nothing.
     *
     * @param  array<string, string|null>  $details  Keys from DETAILS. Without a web address one is made from the name.
     * @param  array{plan_id: int|null, is_trial: bool, access_ends_on: string|null}  $plan
     * @param  string|null  $billing  How its plan is paid: per month or per year.
     * @param  array{name: string, email: string, phone: string|null, password: string|null}  $administrator
     * @return array{madrasa: Tenant, administrator: User, invited: bool}
     */
    public function register(User $actor, array $details, array $plan, ?string $billing, array $administrator, bool $open, ?UploadedFile $logo): array
    {
        $path = null;

        try {
            return DB::transaction(function () use ($actor, $details, $plan, $billing, $administrator, $open, $logo, &$path): array {
                $madrasa = new Tenant;
                $madrasa->forceFill([
                    ...array_filter(array_intersect_key($details, array_flip(self::DETAILS)), filled(...)),
                    ...$plan,
                    'status' => $open ? Tenant::STATUS_ACTIVE : Tenant::STATUS_SUSPENDED,
                    'approved_at' => now(),
                ])->save();

                if ($logo !== null) {
                    $path = $this->logos->store($madrasa, $logo);
                    $madrasa->forceFill(['logo_path' => $path])->save();
                }

                $this->catalogDefaults->seed($madrasa);
                $this->subscriptions->begin($madrasa, $actor, $billing);
                PlatformAuditLog::record($actor, 'registered', null, [
                    'status' => [null, $madrasa->status],
                    'access_ends_on' => [null, $plan['access_ends_on']],
                ], $madrasa);
                $person = $this->giveAdministrator($madrasa, $actor, $administrator);
                $this->databases->begin($madrasa);

                return ['madrasa' => $madrasa, ...$person];
            });
        } catch (Throwable $exception) {
            if ($path !== null) {
                $this->logos->delete(new Tenant, $path);
            }

            throw $exception;
        }
    }

    /**
     * @param  array<string, string|null>  $details
     */
    public function update(Tenant $madrasa, User $actor, array $details, ?UploadedFile $logo, bool $removeLogo): void
    {
        $new = $logo === null ? null : $this->logos->store($madrasa, $logo);

        try {
            $old = DB::transaction(function () use ($madrasa, $actor, $details, $new, $removeLogo): ?string {
                $madrasa = $this->lock($madrasa);
                $before = $madrasa->only(self::DETAILS);
                $oldLogo = $madrasa->logo_path;
                $madrasa->forceFill(array_intersect_key($details, $before));
                if ($new !== null || $removeLogo) {
                    $madrasa->logo_path = $new;
                }
                $madrasa->save();

                $changes = [];
                foreach ($madrasa->only(self::DETAILS) as $field => $value) {
                    if ($before[$field] !== $value) {
                        $changes[$field] = [$before[$field], $value];
                    }
                }
                if ($madrasa->logo_path !== $oldLogo) {
                    $changes['logo'] = [$oldLogo !== null, $madrasa->logo_path !== null];
                }
                if ($changes !== []) {
                    PlatformAuditLog::record($actor, 'details_changed', null, $changes, $madrasa);
                }

                return $madrasa->logo_path === $oldLogo ? null : $oldLogo;
            });
        } catch (Throwable $exception) {
            $this->logos->delete($madrasa, $new);

            throw $exception;
        }

        // Only now: until the change is saved the old logo is still in use.
        $this->logos->delete($madrasa, $old);
    }

    /**
     * For a madrasa that has nobody to run it, for example because an invitation
     * was not accepted. One that has an owner chooses its own people.
     *
     * @param  array{name: string, email: string, phone: string|null, password: string|null}  $administrator
     * @return array{administrator: User, invited: bool}
     */
    public function addAdministrator(Tenant $madrasa, User $actor, array $administrator): array
    {
        return DB::transaction(function () use ($madrasa, $actor, $administrator): array {
            $madrasa = $this->lock($madrasa);

            if ($madrasa->users()->wherePivot('role', Tenant::ROLE_OWNER)->exists()) {
                throw ValidationException::withMessages(['admin_email' => __('This madrasa already has an owner. The owner can add other people.')]);
            }

            return $this->giveAdministrator($madrasa, $actor, $administrator);
        });
    }

    /**
     * A new email gets an account. Someone who already has one is only invited:
     * the account is theirs, so they decide.
     *
     * @param  array{name: string, email: string, phone: string|null, password: string|null}  $data
     * @return array{administrator: User, invited: bool}
     */
    private function giveAdministrator(Tenant $madrasa, User $actor, array $data): array
    {
        $email = mb_strtolower($data['email']);
        $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->lockForUpdate()->first();

        if ($user !== null) {
            if ($user->is_parent_account) {
                throw ValidationException::withMessages(['admin_email' => __('This email belongs to a parent’s login. Use another email for the administrator.')]);
            }
            if (! $user->is_active || in_array($user->registration_status, ['pending', 'rejected', 'suspended'], true)) {
                throw ValidationException::withMessages(['admin_email' => __('The account with this email cannot sign in at the moment. Use another email.')]);
            }
            $this->invitations->invite($madrasa, $user, Tenant::ROLE_OWNER, $actor);
            PlatformAuditLog::record($actor, 'admin_invited', $email, [], $madrasa);

            return ['administrator' => $user, 'invited' => true];
        }

        $user = new User(['name' => $data['name'], 'email' => $email, 'phone' => $data['phone'], 'password' => $data['password'] ?? Str::password(32)]);
        $user->forceFill([
            'email_verified_at' => now(),
            'is_active' => true,
            'must_change_password' => true,
            'registration_status' => 'approved',
            'registration_role' => Tenant::ROLE_OWNER,
            'registration_tenant_id' => $madrasa->id,
            'approved_by' => $actor->id,
            'approved_at' => now(),
        ])->save();
        $madrasa->users()->attach($user->id, ['role' => Tenant::ROLE_OWNER]);
        PlatformDatabase::table('user_approval_logs')->insert([
            'user_id' => $user->id, 'performed_by' => $actor->id, 'action' => 'created', 'tenant_id' => $madrasa->id,
            'previous_status' => null, 'new_status' => 'approved', 'created_at' => now(), 'updated_at' => now(),
        ]);
        PlatformAuditLog::record($actor, 'admin_created', $email, [], $madrasa);

        return ['administrator' => $user, 'invited' => false];
    }

    private function lock(Tenant $madrasa): Tenant
    {
        $fresh = Tenant::query()->whereKey($madrasa->id)->lockForUpdate()->firstOrFail();

        if ($fresh->isGone()) {
            throw ValidationException::withMessages(['action' => __('This madrasa is deleted. Restore it first.')]);
        }

        return $fresh;
    }
}

<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Enums\RegistrationAccountType;
use App\Models\User;
use App\Models\Tenant;
use App\Notifications\RegistrationStatusNotification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    /**
     * Create a tenant-scoped registration request without assigning membership.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function create(array $input): User
    {
        $key = 'registration:'.hash('sha256', (string) request()->ip());
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => 'Too many registration attempts. Please try again later.']);
        }
        RateLimiter::hit($key, 3600);

        $validated = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique(User::class),
            ],
            'phone' => ['nullable', 'string', 'max:32'],
            'account_type' => ['required', Rule::in(RegistrationAccountType::values())],
            'tenant_id' => ['required', 'integer', 'exists:tenants,id'],
            'password' => $this->passwordRules(),
        ])->validate();

        $user = DB::transaction(function () use ($validated): User {
            $tenant = Tenant::query()->findOrFail($validated['tenant_id']);
            $user = new User([
                'name' => $validated['name'],
                'email' => mb_strtolower($validated['email']),
                'phone' => $validated['phone'] ?? null,
                'password' => $validated['password'],
            ]);
            $user->is_parent_account = $validated['account_type'] === 'parent';
            $user->is_active = true;
            $user->registration_status = 'pending';
            $user->registration_role = $validated['account_type'] === 'teacher' ? Tenant::ROLE_STAFF : $validated['account_type'];
            $user->registration_tenant_id = $tenant->id;
            $user->save();

            DB::table('user_approval_logs')->insert([
                'user_id' => $user->id, 'performed_by' => null, 'action' => 'submitted',
                'previous_status' => null, 'new_status' => 'pending',
                'created_at' => now(), 'updated_at' => now(),
            ]);

            return $user;
        });

        try {
            $tenant = Tenant::query()->find($user->registration_tenant_id);
            $tenant?->users()
                ->wherePivotIn('role', [Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN, Tenant::ROLE_BRANCH_ADMIN])
                ->get()
                ->each(fn (User $admin) => $admin->notify(new RegistrationStatusNotification('submitted')));
        } catch (\Throwable $exception) {
            report($exception);
        }

        return $user;
    }
}

<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\URL;

/**
 * A link with which a new account holder chooses their own password. It works
 * for seven days and only once: it is tied to the password it replaces.
 */
class PasswordSetupLink
{
    public const DAYS = 7;

    public function for(User $user): string
    {
        return URL::to(URL::temporarySignedRoute('password-setup.show', now()->addDays(self::DAYS), [
            'user' => $user->id,
            'key' => $this->key($user),
        ], absolute: false));
    }

    public function isValid(User $user, mixed $key): bool
    {
        return $user->must_change_password
            && $user->is_active
            && is_string($key)
            && hash_equals($this->key($user), $key);
    }

    private function key(User $user): string
    {
        return substr(hash_hmac('sha256', $user->id.'|'.$user->password, (string) config('app.key')), 0, 40);
    }
}

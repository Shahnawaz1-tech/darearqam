<?php

namespace App\Services;

use App\Mail\PortalLoginReady;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Throwable;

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

    /**
     * Emails a new account holder a link to choose a password. The link is also
     * returned, because many people have no working email address.
     *
     * @return array{email: string, sent: bool, link: string}
     */
    public function send(User $user, string $madrasa): array
    {
        $link = $this->for($user);
        $sent = false;

        if (config('mail.default') !== 'log') {
            try {
                Mail::to($user->email)->send(new PortalLoginReady($user->name, $user->email, $madrasa, $link));
                $sent = true;
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return ['email' => $user->email, 'sent' => $sent, 'link' => $link];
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

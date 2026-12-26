<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Two-factor sign-in was switched on or off for the reader's own account. */
class TwoFactorChangedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly bool $on) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->on ? __('Two-factor sign-in is on') : __('Two-factor sign-in is off'))
            ->line($this->on
                ? __('From now on, signing in to your account also needs a code from your phone.')
                : __('Your account can be opened with the password alone again.'))
            ->line(__('If this was not you, change your password now and tell the office.'))
            ->action(__('Open security settings'), route('security.edit'));
    }
}

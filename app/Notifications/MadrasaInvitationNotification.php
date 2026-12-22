<?php

namespace App\Notifications;

use App\Models\TenantInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MadrasaInvitationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly string $madrasa)
    {
        // Admission invites inside a transaction; never mail a rolled back invitation.
        $this->afterCommit();
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('You are invited to join :madrasa', ['madrasa' => $this->madrasa]))
            ->line(__(':madrasa has invited your account to join. Nothing changes unless you accept.', ['madrasa' => $this->madrasa]))
            ->action(__('Review invitation'), route('invitations.index'))
            ->line(__('The invitation expires in :days days. Ignore this email if you do not know this madrasa.', ['days' => TenantInvitation::VALID_DAYS]));
    }
}

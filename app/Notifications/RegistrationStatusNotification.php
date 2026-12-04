<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class RegistrationStatusNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly string $action, private readonly ?string $reason = null) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = match ($this->action) {
            'submitted' => ['Registration awaiting review', 'A new account registration is awaiting review in your school dashboard.'],
            'approve' => ['Your account is approved', 'Your account has been approved. You can now sign in to access your school dashboard.'],
            'reject' => ['Registration update', 'Your registration was not approved. Contact the school office if you need help.'],
            'suspend' => ['Account suspended', 'Your account has been suspended. Contact the school office if you need help.'],
            default => ['Account reactivated', 'Your account is active again. You can sign in to access your school dashboard.'],
        };

        $mail = (new MailMessage)->subject($message[0])->greeting('Hello '.$notifiable->name)->line($message[1]);
        if ($this->reason !== null && in_array($this->action, ['reject', 'suspend'], true)) {
            $mail->line('Reason: '.$this->reason);
        }

        return $mail->line('If you have questions, contact your school office.');
    }
}

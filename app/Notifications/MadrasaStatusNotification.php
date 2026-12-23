<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MadrasaStatusNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly string $action,
        private readonly string $madrasa,
        private readonly ?string $reason = null,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        [$subject, $line] = match ($this->action) {
            'applied' => [__('A madrasa has applied'), __(':madrasa has applied and is waiting for your approval.', ['madrasa' => $this->madrasa])],
            'approved' => [__('Your madrasa is approved'), __(':madrasa is approved. You can sign in now and set it up.', ['madrasa' => $this->madrasa])],
            'rejected' => [__('Your madrasa application'), __('The application of :madrasa was not approved.', ['madrasa' => $this->madrasa])],
            'suspended' => [__('Your madrasa is suspended'), __(':madrasa is suspended. Its records are kept, but nobody can open them until it is active again.', ['madrasa' => $this->madrasa])],
            default => [__('Your madrasa is active again'), __(':madrasa is active again. Everyone can sign in as before.', ['madrasa' => $this->madrasa])],
        };

        $mail = (new MailMessage)->subject($subject)->line($line);

        if ($this->reason !== null) {
            $mail->line(__('Reason: :reason', ['reason' => $this->reason]));
        }

        return match ($this->action) {
            'applied' => $mail->action(__('Open the application'), route('platform.madrasas.index', ['status' => 'pending'])),
            'approved', 'reactivated' => $mail->action(__('Sign in'), route('login')),
            default => $mail,
        };
    }
}

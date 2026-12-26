<?php

namespace App\Notifications;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Notification as Notifications;
use Throwable;

class MadrasaStatusNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly string $action,
        private readonly string $madrasa,
        private readonly ?string $reason = null,
    ) {}

    /**
     * Sends it now. The change is already saved, so a mail problem must not undo
     * or hide it.
     *
     * @param  iterable<User|null>  $people
     */
    public static function tell(iterable $people, Tenant $madrasa, string $action, ?string $reason = null): void
    {
        try {
            Notifications::send(collect($people)->filter(), new self($action, $madrasa->name, $reason));
        } catch (Throwable $exception) {
            report($exception);
        }
    }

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
            'deleted' => [__('Your madrasa is removed from the software'), __(':madrasa is removed and nobody can open it. Its records are kept for now, so contact us soon if this is a mistake.', ['madrasa' => $this->madrasa])],
            'plan_cancelled' => [__('Your plan is cancelled'), __('The plan of :madrasa is cancelled. Everything works until its last day, and nothing is deleted after it. Sign in to see the day.', ['madrasa' => $this->madrasa])],
            'plan_resumed' => [__('Your plan continues'), __('The plan of :madrasa is no longer cancelled.', ['madrasa' => $this->madrasa])],
            default => [__('Your madrasa is active again'), __(':madrasa is active again. Everyone can sign in as before.', ['madrasa' => $this->madrasa])],
        };

        $mail = (new MailMessage)->subject($subject)->line($line);

        if ($this->reason !== null) {
            $mail->line(__('Reason: :reason', ['reason' => $this->reason]));
        }

        return match ($this->action) {
            'applied' => $mail->action(__('Open the application'), route('platform.madrasas.index', ['status' => 'pending'])),
            'approved', 'reactivated', 'restored', 'plan_cancelled', 'plan_resumed' => $mail->action(__('Sign in'), route('login')),
            default => $mail,
        };
    }
}

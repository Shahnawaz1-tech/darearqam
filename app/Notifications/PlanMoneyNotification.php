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

/** An invoice of the platform owner to a madrasa, or a payment for one. */
class PlanMoneyNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $event,
        private readonly string $madrasa,
        private readonly string $number,
        private readonly int $amount,
        private readonly ?string $reason = null,
    ) {}

    /**
     * The money is already written down, so a mail problem must not undo or hide it.
     *
     * @param  iterable<User>  $people
     */
    public static function tell(iterable $people, string $event, Tenant $madrasa, string $number, int $amount, ?string $reason = null): void
    {
        try {
            Notifications::send(collect($people), new self($event, $madrasa->name, $number, $amount, $reason));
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
        $words = ['madrasa' => $this->madrasa, 'number' => $this->number, 'amount' => number_format($this->amount)];
        [$subject, $line] = match ($this->event) {
            'invoice' => [__('New invoice for your plan'), __('Invoice :number of Rs :amount is ready for :madrasa. Sign in to see it and how to pay.', $words)],
            'payment_sent' => [__('A payment waits to be checked'), __(':madrasa says it has paid Rs :amount (:number). Look in your account before you confirm it.', $words)],
            'payment_verified' => [__('Your payment is confirmed'), __('We received Rs :amount for :madrasa (:number). Thank you.', $words)],
            'payment_refused' => [__('Your payment could not be confirmed'), __('The payment of Rs :amount for :madrasa (:number) could not be confirmed.', $words)],
            default => [__('Money was paid back to you'), __('Rs :amount was paid back to :madrasa (:number).', $words)],
        };

        $mail = (new MailMessage)->subject($subject)->line($line);
        if ($this->reason !== null) {
            $mail->line(__('Reason: :reason', ['reason' => $this->reason]));
        }

        return $this->event === 'payment_sent'
            ? $mail->action(__('Check the payment'), route('platform.payments.index', ['state' => 'waiting']))
            : $mail->action(__('Open plan and payments'), route('admin.plan.index'));
    }
}

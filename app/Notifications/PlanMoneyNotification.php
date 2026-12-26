<?php

namespace App\Notifications;

use App\Enums\PlatformRole;
use App\Models\Tenant;
use App\Models\User;
use App\Support\MoneyText;
use Carbon\CarbonImmutable;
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
        /** The plan's new last day, when the payment moved it. */
        private readonly ?string $until = null,
    ) {}

    /**
     * The money is already written down, so a mail problem must not undo or hide it.
     *
     * @param  iterable<User>  $people
     */
    public static function tell(iterable $people, string $event, Tenant $madrasa, string $number, int $amount, ?string $reason = null, ?string $until = null): void
    {
        try {
            Notifications::send(collect($people), new self($event, $madrasa->name, $number, $amount, $reason, $until));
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
            'payment_online' => [__('A madrasa has paid online'), __(':madrasa paid Rs :amount online (:number). The payment gateway confirmed it, so it already counts.', $words)],
            'payment_online_extra' => [__('An online payment needs your decision'), __(':madrasa paid Rs :amount online (:number), but the invoice was already paid or cancelled. Choose what the money is for, or pay it back.', $words)],
            'payment_online_odd' => [__('An online payment does not fit'), __('The payment gateway reports a payment of :madrasa (:number) that does not fit what was asked for (Rs :amount). It does not count. Look at it in the account of the gateway.', $words)],
            'payment_verified' => [__('Your payment is confirmed'), __('We received Rs :amount for :madrasa (:number). Thank you.', $words)],
            'payment_refused' => [__('Your payment could not be confirmed'), __('The payment of Rs :amount for :madrasa (:number) could not be confirmed.', $words)],
            default => [__('Money was paid back to you'), __('Rs :amount was paid back to :madrasa (:number).', $words)],
        };

        $mail = (new MailMessage)->subject($subject)->line($line);
        if ($this->reason !== null) {
            $mail->line(__('Reason: :reason', ['reason' => $this->reason]));
        }
        if ($this->until !== null) {
            $mail->line(__('The plan now runs until :day.', ['day' => MoneyText::day(CarbonImmutable::parse($this->until))]));
        }

        return match ($this->event) {
            'payment_sent', 'payment_online_extra' => $mail->action(__('Check the payment'), route('platform.payments.index', ['state' => 'waiting'])),
            'payment_online' => $mail->action(__('Open the payments'), route('platform.payments.index')),
            // It is only in the list of online payments, which nobody but the owner may open.
            'payment_online_odd' => $notifiable instanceof User && $notifiable->platformRole() === PlatformRole::Owner
                ? $mail->action(__('Check the payment'), route('platform.accounts.index'))
                : $mail,
            default => $mail->action(__('Open plan and payments'), route('admin.plan.index')),
        };
    }
}

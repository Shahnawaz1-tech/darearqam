<?php

namespace App\Notifications;

use App\Support\MoneyText;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** What the owners of a madrasa should know about their plan before it surprises them; see PlanReminders. */
class PlanReminderNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $what,
        private readonly string $madrasa,
        private readonly bool $trial = false,
        /** The last day of the plan, or the day an invoice had to be paid. */
        private readonly ?string $endsOn = null,
        private readonly ?string $readOnlyFrom = null,
        private readonly ?string $number = null,
        private readonly int $amount = 0,
        /** Of the room for files, in GB. */
        private readonly ?string $used = null,
        private readonly ?string $limit = null,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        // Made here and not before: only now the language of the reader is set.
        $words = [
            'madrasa' => $this->madrasa, 'day' => $this->day($this->endsOn), 'from' => $this->day($this->readOnlyFrom),
            'number' => (string) $this->number, 'amount' => number_format($this->amount),
            'used' => (string) $this->used, 'limit' => (string) $this->limit,
        ];
        [$subject, $line] = match ($this->what) {
            'reminded_invoice' => [__('An invoice for your plan is late'), __('Rs :amount of invoice :number for :madrasa had to be paid by :day. If you have paid already, tell us on the page "Plan and payments".', $words)],
            'reminded_storage' => [__('Your room for files is nearly full'), __('The files of :madrasa take :used of :limit GB. When it is full, no new files can be uploaded, but everything else keeps working. Delete files that are not needed, or contact us for more room.', $words)],
            'reminded_read_only' => $this->trial
                ? [__('Your free trial is over'), __('The free trial of :madrasa ended on :day. Records can still be read, but nothing can be added or changed until you have a plan. Contact us to continue.', $words)]
                : [__('Your plan is over'), __('The plan of :madrasa ended on :day. Records can still be read, but nothing can be added or changed until it is renewed. Contact us to renew it.', $words)],
            'reminded_ended' => $this->trial
                ? [__('Your free trial has ended'), __('The free trial of :madrasa ended on :day. Everything still works for now, but from :from records can only be read.', $words)]
                : [__('Your plan has ended'), __('The plan of :madrasa ended on :day. Everything still works for now, but from :from records can only be read.', $words)],
            default => $this->trial
                ? [__('Your free trial ends soon'), __('The free trial of :madrasa runs until :day. Contact us before then to continue, so that your work is not interrupted.', $words)]
                : [__('Your plan ends soon'), __('The plan of :madrasa runs until :day. Contact us before then to renew it, so that your work is not interrupted.', $words)],
        };

        $mail = (new MailMessage)->subject($subject)->line($line);
        if ($this->what !== 'reminded_invoice') {
            $mail->line(__('Nothing is deleted.'));
        }

        return $mail->action(__('Open plan and payments'), route('admin.plan.index'));
    }

    private function day(?string $day): string
    {
        return MoneyText::day($day === null ? null : CarbonImmutable::parse($day));
    }
}

<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** What broke on the server, and what is in order again. Sent at once, because the queue may be what broke. */
class ServerNews extends Notification
{
    /** So many kinds of errors are named; the page Server has all. */
    private const NAMED = 5;

    /**
     * @param  list<array{key: string, title: string, text: string, group: string, state: string}>  $broken
     * @param  list<array{key: string, title: string, text: string, group: string, state: string}>  $well
     * @param  list<array{what: string, place: string, page: string|null, count: int, first: int, last: int}>  $errors
     */
    public function __construct(public readonly array $broken, public readonly array $well, public readonly array $errors, public readonly bool $test = false) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->subject());

        if ($this->test) {
            return $mail->line(__('This is a test. An email like this one comes when something on the server breaks.'))
                ->line(__('You do not have to do anything.'));
        }
        if ($this->broken !== []) {
            $mail->error();
        }
        foreach ($this->broken as $item) {
            $mail->line("**{$item['title']}:** {$item['text']}");
        }
        foreach ($this->well as $item) {
            $mail->line('**'.__('In order again: :what', ['what' => $item['title']]).'**');
        }
        if ($this->errors !== []) {
            $mail->line(__('The software had errors: a page, or some work in the background, did not do what it should. Show this to whoever looks after the software:'));
            foreach (array_slice($this->errors, 0, self::NAMED) as $kind) {
                $mail->line("`{$kind['what']}` `{$kind['place']}`".($kind['page'] === null ? '' : " `/{$kind['page']}`").' – '.__(':count times', ['count' => $kind['count']]));
            }
            if (count($this->errors) > self::NAMED) {
                $mail->line(__('And :count more.', ['count' => count($this->errors) - self::NAMED]));
            }
        }

        return $mail->action(__('Open the page Server'), route('platform.server'));
    }

    private function subject(): string
    {
        $names = fn (array $items): string => implode(in_array(app()->getLocale(), ['ur', 'ar'], true) ? '، ' : ', ', array_column($items, 'title'));

        return match (true) {
            $this->test => __('Test: messages from your server arrive'),
            $this->broken !== [] => __('Something on the server is broken: :what', ['what' => $names($this->broken)]),
            $this->errors !== [] => __('The software had errors'),
            default => __('In order again: :what', ['what' => $names($this->well)]),
        };
    }
}

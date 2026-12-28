<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** A teacher asks the office to open a locked mark, or the office has answered. */
class ExamRecheckNews extends Notification
{
    use Queueable;

    /**
     * @param  string  $what  asked, approved or rejected.
     * @param  array<string, string>  $words  The student, subject and exam, and who asks.
     */
    public function __construct(
        private readonly int $tenantId,
        private readonly string $what,
        private readonly array $words,
        private readonly string $url,
        private readonly string $language,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        [$title, $message] = match ($this->what) {
            'asked' => [__('Recheck requested', [], $this->language), __(':teacher asks to correct the mark of :student in :subject (:exam).', $this->words, $this->language)],
            'approved' => [__('Recheck approved', [], $this->language), __('You can now correct the mark of :student in :subject (:exam) once.', $this->words, $this->language)],
            default => [__('Recheck refused', [], $this->language), __('The mark of :student in :subject (:exam) stays as it is.', $this->words, $this->language)],
        };

        return [
            // The bell shows only what belongs to the open madrasa.
            'tenant_id' => $this->tenantId,
            'type' => 'exams',
            'category' => 'exams',
            'title' => $title,
            'message' => $message,
            'action_url' => $this->url,
            'action_label' => __('Open', [], $this->language),
        ];
    }
}

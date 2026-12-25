<?php

namespace App\Notifications;

use App\Models\SyllabusAlert;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** Puts a syllabus alert in the person's notifications. */
class SyllabusAlertRaised extends Notification
{
    use Queueable;

    public function __construct(private readonly SyllabusAlert $alert, private readonly string $action) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            // The bell shows only what belongs to the open madrasa.
            'tenant_id' => $this->alert->tenant_id,
            'type' => 'syllabus',
            'category' => 'syllabus',
            'title' => $this->alert->title,
            'message' => $this->alert->message,
            'action_url' => $this->alert->action_url,
            'action_label' => $this->action,
        ];
    }
}

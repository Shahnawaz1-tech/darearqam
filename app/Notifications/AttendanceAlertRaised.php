<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

/** News about attendance or leave in the app. The category is what the notification centre sorts by. */
class AttendanceAlertRaised extends Notification
{
    use Queueable;

    public function __construct(
        private readonly int $tenantId,
        private readonly string $title,
        private readonly string $message,
        private readonly string $url,
        private readonly string $action,
        private readonly ?int $studentId = null,
        private readonly string $category = 'attendance',
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database', 'broadcast'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'tenant_id' => $this->tenantId,
            'type' => 'attendance',
            'category' => $this->category,
            'title' => $this->title,
            'message' => $this->message,
            'action_url' => $this->url,
            'action_label' => $this->action,
            ...($this->studentId === null ? [] : ['student_id' => $this->studentId]),
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }
}

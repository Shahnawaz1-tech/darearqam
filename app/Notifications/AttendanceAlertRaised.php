<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

class AttendanceAlertRaised extends Notification
{
    use Queueable;

    public function __construct(
        private readonly int $tenantId,
        private readonly int $studentId,
        private readonly string $studentName,
        private readonly string $alertType,
        private readonly int $occurrences,
        private readonly int $days,
    ) {}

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
            'category' => 'attendance',
            'title' => 'Repeated attendance issue',
            'message' => "{$this->studentName} has been {$this->alertType} {$this->occurrences} times in the last {$this->days} days.",
            'action_url' => "/admin/students/{$this->studentId}",
            'action_label' => 'View student',
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }
}

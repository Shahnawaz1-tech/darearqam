<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class SyllabusCoverageReminder extends Notification
{
    public function __construct(private readonly int $targetId, private readonly string $subjectName, private readonly string $term) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'syllabus_reminder',
            'category' => 'academic',
            'title' => 'Syllabus coverage reminder',
            'message' => "Please submit your {$this->term} coverage for {$this->subjectName}.",
            'action_url' => '/teacher/syllabus',
            'action_label' => 'Open my syllabus',
        ];
    }
}

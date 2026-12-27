<?php

namespace App\Jobs;

use App\Services\PlanReminders;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Tells madrasas in time that their trial or plan ends, and that an invoice is late. */
class SendPlanReminders implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 300;

    public function handle(PlanReminders $reminders): void
    {
        $reminders->send();
    }
}

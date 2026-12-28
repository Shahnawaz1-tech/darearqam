<?php

namespace App\Jobs;

use App\Models\Tenant;
use App\Services\Attendance\Reminders;
use App\Support\Homepage\PublicTenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/** Runs every five minutes and asks for the registers that are due, on the clock of each madrasa. */
class SendAttendanceReminders implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function handle(): void
    {
        Tenant::query()->where('status', Tenant::STATUS_ACTIVE)->orderBy('id')->each(function (Tenant $madrasa): void {
            if (! $madrasa->isWritable() || $madrasa->waitsForDatabase()) {
                return;
            }
            try {
                PublicTenant::run($madrasa, fn () => app(Reminders::class)->run($madrasa));
            } catch (Throwable $exception) {
                // One madrasa's trouble does not keep the others from their reminders.
                report($exception);
            }
        });
    }
}

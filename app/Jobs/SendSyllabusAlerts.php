<?php

namespace App\Jobs;

use App\Models\Tenant;
use App\Services\Syllabus\SyllabusAlerts;
use App\Services\Syllabus\SyllabusSettings;
use App\Support\Homepage\PublicTenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/**
 * Runs every hour and gives the syllabus alerts of each madrasa at the hour it
 * chose, on its own clock.
 */
class SendSyllabusAlerts implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function handle(): void
    {
        Tenant::query()->where('status', Tenant::STATUS_ACTIVE)->orderBy('id')->each(function (Tenant $madrasa): void {
            if (! $madrasa->isWritable() || $madrasa->waitsForDatabase()) {
                return;
            }
            try {
                PublicTenant::run($madrasa, function () use ($madrasa): void {
                    if (now($madrasa->timezone ?: 'Asia/Karachi')->hour === app(SyllabusSettings::class)->all()['send_hour']) {
                        app(SyllabusAlerts::class)->send();
                    }
                });
            } catch (Throwable $exception) {
                // One madrasa's trouble does not keep the others from their alerts.
                report($exception);
            }
        });
    }
}

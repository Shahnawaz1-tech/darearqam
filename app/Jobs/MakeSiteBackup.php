<?php

namespace App\Jobs;

use App\Services\SiteBackup;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** A backup that the platform's owner asked for on the page Server. The nightly one is a command. */
class MakeSiteBackup implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** Set from the button until the work is done, so the page can say that one is on its way. */
    public const ASKED = 'site-backup-asked';

    public int $tries = 1;

    public int $timeout = 1800;

    public int $uniqueFor = 1800;

    public function handle(SiteBackup $backups): void
    {
        try {
            $backups->run();
        } catch (Throwable $exception) {
            // The owners have been told.
            report($exception);
        } finally {
            Cache::forget(self::ASKED);
        }
    }

    public function failed(?Throwable $exception): void
    {
        Cache::forget(self::ASKED);
    }
}

<?php

namespace App\Jobs;

use App\Services\OnlinePayments;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Finds online payments whose payer closed the page before coming back. */
class CheckOnlinePayments implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** Each question can take some seconds. */
    public int $timeout = 300;

    public function handle(OnlinePayments $online): void
    {
        $online->checkOpen();
    }
}

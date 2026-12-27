<?php

namespace App\Jobs;

use App\Services\ServerCheck;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Writes down that a queue worker is there to do it; see ServerCheck. */
class ServerBeat implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** Without a worker only one waits, not one for every five minutes. */
    public int $uniqueFor = 6 * 60 * 60;

    public function handle(): void
    {
        ServerCheck::beat(ServerCheck::WORKER);
    }
}

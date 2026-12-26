<?php

namespace App\Console\Commands\Concerns;

use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

trait SaysWhy
{
    /** Our own words, or a hint to the log: a message of the database can hold people's data. */
    private function sayWhy(Throwable $exception, string $what): int
    {
        // A command that refuses with a reason is no error of the software, which its owner would be told.
        $refused = $exception::class === RuntimeException::class;
        $refused ? Log::error($exception->getMessage(), ['exception' => $exception]) : report($exception);
        $this->error($what.' '.($refused ? $exception->getMessage() : 'The cause is in the log.'));

        return self::FAILURE;
    }
}

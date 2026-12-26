<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\SaysWhy;
use App\Services\ServerWatch as Watch;
use Illuminate\Console\Command;
use Throwable;

/** Has its own line in the server's crontab, because it also watches the scheduler. */
class ServerWatch extends Command
{
    use SaysWhy;

    protected $signature = 'server:watch';

    protected $description = 'Look whether something on the server is broken, and tell the owners of the platform by email. Runs every five minutes';

    public function handle(Watch $watch): int
    {
        try {
            $told = $watch->look();
        } catch (Throwable $exception) {
            return $this->sayWhy($exception, 'Nobody could be told.');
        }
        $this->line(match ($told) {
            null => 'This is a developer\'s computer, so nobody is told anything.', '' => 'Nothing new to tell.', default => "Told: {$told}.",
        });

        return self::SUCCESS;
    }
}

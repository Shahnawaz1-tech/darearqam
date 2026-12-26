<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\FindsMadrasa;
use App\Services\MadrasaMove;
use Illuminate\Console\Command;
use RuntimeException;

class MadrasaSharedDatabase extends Command
{
    use FindsMadrasa;

    protected $signature = 'madrasa:shared-database {madrasa : Its number or web address}';

    protected $description = 'Go back to the shared database, as long as nothing was changed since the move';

    public function handle(MadrasaMove $move): int
    {
        $madrasa = $this->madrasa();
        if ($madrasa === null || ! $this->isClosed()) {
            return self::FAILURE;
        }

        try {
            $move->back($madrasa);
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
        $this->info("{$madrasa->name} uses the shared database again. Its own database was left as it is.");

        return self::SUCCESS;
    }
}

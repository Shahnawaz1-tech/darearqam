<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\MadrasaStorage;
use Illuminate\Console\Command;
use Throwable;

/** Uploads only add to what is written down. This looks at the files again, so that deleted ones no longer count. */
class MadrasaCountFiles extends Command
{
    protected $signature = 'madrasa:count-files';

    protected $description = 'Count how much room the files of every madrasa take';

    public function handle(MadrasaStorage $storage): int
    {
        $bad = 0;

        foreach (Tenant::query()->lazyById(100) as $madrasa) {
            if ($madrasa->isErased()) {
                continue;
            }
            try {
                $this->line("{$madrasa->name}: ".MadrasaStorage::gigabytes($storage->count($madrasa)).' GB');
            } catch (Throwable $exception) {
                report($exception);
                $this->error("{$madrasa->name}: its files could not be read; see the log");
                $bad++;
            }
        }

        return $bad === 0 ? self::SUCCESS : self::FAILURE;
    }
}

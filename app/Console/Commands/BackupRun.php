<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\SaysWhy;
use App\Services\SiteBackup;
use Illuminate\Console\Command;
use Illuminate\Support\Number;
use Throwable;

class BackupRun extends Command
{
    use SaysWhy;

    protected $signature = 'backup:run';

    protected $description = 'Make a backup of every database and every uploaded file. Runs by itself every night';

    public function handle(SiteBackup $backups): int
    {
        try {
            $name = $backups->run();
        } catch (Throwable $exception) {
            return $this->sayWhy($exception, 'No backup was made.');
        }

        $place = $backups->place();
        $list = $place->contents($name);
        foreach ($list['databases'] as $database) {
            $this->line("Database {$database['name']}: {$database['tables']} tables, ".Number::fileSize($database['bytes']));
        }
        $this->line("Files: {$list['files']['count']}, ".Number::fileSize($list['files']['bytes']));
        $this->info("The backup {$name} is made: ".$place->pathOf($name));

        if (config('backup.second_place') === null) {
            $this->warn('It is only on this computer. Set BACKUP_SECOND_PLACE to a folder on another disk or computer.');
        } elseif (! isset($place->notes($name)['copied_at'])) {
            $this->error('It could not be copied to the second place. The cause is in the log.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}

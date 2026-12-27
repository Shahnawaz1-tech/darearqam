<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\SaysWhy;
use App\Services\SiteBackup;
use Illuminate\Console\Command;
use Throwable;

class BackupTry extends Command
{
    use SaysWhy;

    protected $signature = 'backup:try {backup? : Its name. The newest one, if you give none}';

    protected $description = 'Bring a backup back into the empty database BACKUP_TEST_DATABASE and compare it. The site is not touched';

    public function handle(SiteBackup $backups): int
    {
        try {
            $name = $backups->try($this->argument('backup'));
        } catch (Throwable $exception) {
            return $this->sayWhy($exception, 'The backup could not be tried.');
        }
        $this->info("The backup {$name} came back complete: every table is the same, and every file is there.");

        return self::SUCCESS;
    }
}

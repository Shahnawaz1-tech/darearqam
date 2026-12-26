<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\SaysWhy;
use App\Services\BackupPlace;
use App\Services\SiteBackup;
use App\Tenancy\PlatformDatabase;
use Illuminate\Console\Command;
use Throwable;

/** Only on the server: it replaces everything that is there. */
class BackupBringBack extends Command
{
    use SaysWhy;

    protected $signature = 'backup:bring-back
        {backup? : Its name. Without it you get the list}
        {--from= : A folder with backups, if they are not in the usual one, for example the second place}
        {--replace= : The name of the database whose records are replaced, instead of typing it}';

    protected $description = 'Put the whole site back as it was in a backup. What is there now is saved first';

    public function handle(SiteBackup $backups): int
    {
        try {
            $from = $this->option('from');
            $place = $from === null ? $backups->place() : new BackupPlace(rtrim(str_replace('\\', '/', $from), '/'));
            $name = $this->argument('backup');
            if ($name === null) {
                return $this->list($place);
            }

            $list = $place->contents($name);
            $database = PlatformDatabase::connection()->getDatabaseName();
            if ($backups->inUse()) {
                if (! app()->isDownForMaintenance()) {
                    $this->error('Close the website first with "php artisan down", and run this again. People must not enter records that are replaced.');

                    return self::FAILURE;
                }
                $this->warn("The database {$database} will be replaced by the backup of {$list['made_at']}. What was entered since then is lost for the site, and stays only in a backup that is made first.");
                $typed = $this->option('replace') ?? ($this->input->isInteractive() ? $this->ask('Type the name of the database to go on') : null);
                if ($typed !== $database) {
                    $this->error('That is not its name, so nothing was changed.');

                    return self::FAILURE;
                }
            }

            $done = $backups->bringBack($name, $place);
        } catch (Throwable $exception) {
            return $this->sayWhy($exception, 'It stopped.');
        }

        $this->info("The site is as it was on {$list['made_at']}. Files put back: {$done['files']}.");
        if ($done['before'] !== null) {
            $this->line("What was there before is the backup {$done['before']}.");
        }
        $this->line('Now run these: php artisan migrate --force, php artisan cache:clear, php artisan queue:restart, php artisan up');

        return self::SUCCESS;
    }

    private function list(BackupPlace $place): int
    {
        $names = $place->names();
        foreach ($names as $name) {
            $tried = $place->notes($name)['tried_well'] ?? null;
            $this->line($name.match ($tried) {
                true => '  brought back as a test, complete', false => '  DID NOT WORK when it was tried', default => '',
            });
        }
        $this->line($names === [] ? 'There is no backup here.' : 'Run: php artisan backup:bring-back NAME');

        return $names === [] ? self::FAILURE : self::SUCCESS;
    }
}

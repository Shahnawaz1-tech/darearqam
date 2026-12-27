<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\FindsMadrasa;
use App\Services\MadrasaDatabaseBuilder;
use App\Services\MadrasaMove;
use App\Tenancy\MadrasaDatabases;
use Illuminate\Console\Command;

class MadrasaOwnDatabase extends Command
{
    use FindsMadrasa;

    protected $signature = 'madrasa:own-database {madrasa : Its number or web address}
        {--switch : Use the new database from now on. Without this it is only copied and compared}
        {--again : Empty the database that an earlier try left behind and start over}';

    protected $description = 'Copy one madrasa into a database of its own, compare every row, and switch to it';

    public function handle(MadrasaMove $move, MadrasaDatabaseBuilder $builder, MadrasaDatabases $databases): int
    {
        $madrasa = $this->madrasa();
        if ($madrasa === null) {
            return self::FAILURE;
        }
        if ($madrasa->hasOwnDatabase()) {
            $this->info("{$madrasa->name} already has its own database.");

            return self::SUCCESS;
        }
        if ($move->busy($madrasa)) {
            $this->error('Its database is being made at this moment. Wait until that is finished.');

            return self::FAILURE;
        }
        if ($this->option('switch') && ! $this->isClosed()) {
            return self::FAILURE;
        }

        $problems = $move->problems($madrasa);
        if ($problems !== []) {
            $this->error('Nothing was copied. These rows need a decision first:');
            $this->line(implode("\n", $problems));

            return self::FAILURE;
        }

        $name = $builder->nameFor($madrasa);
        if ($this->option('again')) {
            $builder->clear($madrasa, $name);
        }
        $copied = $move->copy($madrasa, fn (string $step) => $this->line(MadrasaMove::STEPS[$step].' ...'));
        $this->info("Copied {$copied['rows']} rows in {$copied['tables']} tables, and {$copied['people']} people.");

        $this->line(MadrasaMove::STEPS['compare'].' ...');
        $different = $move->differences($madrasa, $databases->open($madrasa, $name));
        if ($different !== []) {
            $this->error('The copy is not the same, so nothing was switched:');
            $this->line(implode("\n", $different));

            return self::FAILURE;
        }
        $this->info('Every row, every amount and every link is the same.');

        if (! $this->option('switch')) {
            $this->line("{$madrasa->name} still uses the shared database. To switch, close the website and run this again with --again --switch.");

            return self::SUCCESS;
        }

        $move->switch($madrasa);
        $this->info("{$madrasa->name} now uses {$name}. Its rows in the shared database were left as they are.");

        return self::SUCCESS;
    }
}

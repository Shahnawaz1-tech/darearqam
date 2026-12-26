<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Tenancy\MadrasaDatabases;
use Illuminate\Console\Command;
use Throwable;

class MadrasaMigrate extends Command
{
    protected $signature = 'madrasa:migrate';

    protected $description = 'Bring changes to madrasa tables to every database that belongs to one madrasa. Run it after "migrate"';

    public function handle(MadrasaDatabases $databases): int
    {
        $failed = 0;
        $madrasas = MadrasaDatabases::enabled()
            ? Tenant::query()->where('database_state', MadrasaDatabases::OWN)->orderBy('id')->get() : [];

        foreach ($madrasas as $madrasa) {
            $this->line("{$madrasa->name}:");
            try {
                $failed += $this->call('migrate', [
                    '--database' => $databases->connection($madrasa)?->getName(),
                    '--path' => database_path('migrations/madrasa'), '--realpath' => true, '--force' => true,
                ]) === self::SUCCESS ? 0 : 1;
            } catch (Throwable $exception) {
                // The others still get it. This one is named at the end and can be run again.
                $this->error($exception->getMessage());
                $failed++;
            }
        }

        $this->{$failed === 0 ? 'info' : 'error'}(count($madrasas)." databases, {$failed} failed.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}

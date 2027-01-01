<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use Database\Seeders\AcademicSetupDemoSeeder;
use Illuminate\Console\Command;

class SeedAcademicDemo extends Command
{
    protected $signature = 'academics:seed-demo {tenant : Madrasa tenant ID}';

    protected $description = 'Add academic setup demo records to a local madrasa';

    public function handle(AcademicSetupDemoSeeder $seeder): int
    {
        $tenant = Tenant::query()->findOrFail($this->argument('tenant'));
        $counts = $seeder->seed($tenant);
        $this->info('Created '.implode(', ', array_map(
            fn (string $key, int $count): string => "{$count} {$key}",
            array_keys($counts), array_values($counts),
        )).'.');

        return self::SUCCESS;
    }
}

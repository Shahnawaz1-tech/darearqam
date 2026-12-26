<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\MadrasaCodes;
use App\Services\MadrasaCounts;
use App\Services\MadrasaDatabaseBuilder;
use App\Services\MadrasaMove;
use App\Services\MadrasaPeople;
use App\Tenancy\MadrasaDatabases;
use Illuminate\Console\Command;
use Throwable;

class MadrasaCheck extends Command
{
    protected $signature = 'madrasa:check';

    protected $description = 'Look for problems in the databases that belong to one madrasa, and bring names, numbers and codes up to date';

    public function handle(
        MadrasaDatabases $databases,
        MadrasaDatabaseBuilder $builder,
        MadrasaMove $move,
        MadrasaPeople $people,
        MadrasaCodes $codes,
        MadrasaCounts $counts,
    ): int {
        $bad = 0;
        $madrasas = MadrasaDatabases::enabled()
            ? Tenant::query()->where('database_state', MadrasaDatabases::OWN)->orderBy('id')->get() : [];

        foreach ($madrasas as $madrasa) {
            try {
                $own = $databases->connection($madrasa) ?? throw new \LogicException('No database.');
                $listed = $people->refresh($madrasa, $own);
                $codes->collect($madrasa);
                $counts->refresh($madrasa);
                $problems = [...$builder->differences($own), ...$move->broken($own), ...$move->strangeBranches($madrasa, $own)];
            } catch (Throwable $exception) {
                report($exception);
                $problems = ['could not be opened or read; see the log'];
                $listed = ['listed' => 0, 'removed' => 0];
            }

            $this->line("{$madrasa->name}: {$listed['listed']} people, {$listed['removed']} removed, ".count($problems).' problems');
            foreach ($problems as $problem) {
                $this->error("  {$problem}");
            }
            $bad += $problems === [] ? 0 : 1;
        }

        $this->{$bad === 0 ? 'info' : 'error'}(count($madrasas)." databases, {$bad} with problems.");

        return $bad === 0 ? self::SUCCESS : self::FAILURE;
    }
}

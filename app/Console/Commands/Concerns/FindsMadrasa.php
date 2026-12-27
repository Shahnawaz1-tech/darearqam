<?php

namespace App\Console\Commands\Concerns;

use App\Models\Tenant;
use App\Tenancy\MadrasaDatabases;

trait FindsMadrasa
{
    /** Null after saying what is wrong. */
    private function madrasa(): ?Tenant
    {
        if (! MadrasaDatabases::enabled()) {
            $this->error('Separate databases are switched off. Set MADRASA_OWN_DATABASES=true first; see docs/SEPARATE_DATABASES.md.');

            return null;
        }

        $given = (string) $this->argument('madrasa');
        $madrasa = Tenant::query()->where(ctype_digit($given) ? 'id' : 'slug', $given)->first();
        if ($madrasa === null) {
            $this->error('No madrasa has this number or web address.');
        }

        return $madrasa;
    }

    /** People must not save records in a place that is being left. */
    private function isClosed(): bool
    {
        if (app()->isDownForMaintenance()) {
            return true;
        }
        $this->error('Close the website first with "php artisan down", make a backup, and run this again.');

        return false;
    }
}

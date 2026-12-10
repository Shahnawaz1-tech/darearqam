<?php

namespace Database\Seeders;

use App\Models\Tenant;
use App\Services\AdmissionCatalogDefaults;
use Illuminate\Database\Seeder;

class AdmissionCatalogSeeder extends Seeder
{
    public function run(): void
    {
        foreach (Tenant::query()->get() as $tenant) {
            app(AdmissionCatalogDefaults::class)->seed($tenant);
        }
    }
}

<?php

use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;
use App\Providers\MadrasaDatabaseServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
    MadrasaDatabaseServiceProvider::class,
];

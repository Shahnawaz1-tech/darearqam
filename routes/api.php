<?php

use App\Http\Controllers\OfflineAttendanceSyncController;
use Illuminate\Support\Facades\Route;

Route::post('offline/sync', OfflineAttendanceSyncController::class)
    ->middleware('throttle:30,1')
    ->name('offline.sync');

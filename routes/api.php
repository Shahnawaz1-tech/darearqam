<?php

use App\Http\Controllers\GatewayCallbackController;
use App\Http\Controllers\OfflineAttendanceSyncController;
use Illuminate\Support\Facades\Route;

Route::post('offline/sync', OfflineAttendanceSyncController::class)
    ->middleware('throttle:30,1')
    ->name('offline.sync');

// Payment gateways: the payer coming back, and the gateway's own call. No session
// here, see the controller. JazzCash sends the payer back with a form.
Route::match(['get', 'post'], 'gateways/{gateway}/back/{reference}', [GatewayCallbackController::class, 'back'])
    ->where('reference', '[A-Z0-9]{20}')->middleware('throttle:60,1')->name('gateways.back');
Route::post('gateways/{gateway}/news', [GatewayCallbackController::class, 'news'])
    ->middleware('throttle:120,1')->name('gateways.news');

<?php

use App\Http\Controllers\SmokeController;
use Illuminate\Support\Facades\Route;

// Semua endpoint hanya GET (read-only) dan dibatasi 60 permintaan per menit per pengunjung
Route::middleware('throttle:60,1')->group(function () {
    Route::get('summary', [SmokeController::class, 'summary']);
    Route::get('cities', [SmokeController::class, 'cities']);
    Route::get('map', [SmokeController::class, 'map']);
    Route::get('hotspots', [SmokeController::class, 'hotspotPoints']);
    Route::get('trend/{city}', [SmokeController::class, 'trend']);
    Route::get('ranking', [SmokeController::class, 'ranking']);
});
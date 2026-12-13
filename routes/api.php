<?php

use App\Http\Controllers\Api\Esp32Controller;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API para dispositivos ESP32 (prefijo /api, sin sesion ni CSRF; se autentican con su token)
|--------------------------------------------------------------------------
*/
Route::prefix('esp32')->middleware('throttle:120,1')->group(function () {
    Route::get('/ping', [Esp32Controller::class, 'ping'])->name('api.esp32.ping');
    Route::post('/lecturas', [Esp32Controller::class, 'lecturas'])->name('api.esp32.lecturas');
    Route::get('/config', [Esp32Controller::class, 'config'])->name('api.esp32.config');
});

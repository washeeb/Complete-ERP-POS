<?php

use Illuminate\Support\Facades\Route;
use Modules\Electronics\Http\Api\ElectronicsController;

// Included by routes/api.php inside the till API group (device token, signed-in person), so its middleware applies.

// Electronics: serial / warranty lookup and repair job cards.
Route::get('serials/{serial}', [ElectronicsController::class, 'serial'])->where('serial', '[A-Za-z0-9 \-]{2,80}');
Route::get('repairs', [ElectronicsController::class, 'index']);
Route::post('repairs', [ElectronicsController::class, 'open']);
Route::post('repairs/{id}/status', [ElectronicsController::class, 'status'])->whereUuid('id');
Route::post('repairs/{id}/lines', [ElectronicsController::class, 'lines'])->whereUuid('id');
Route::post('repairs/{id}/hand-over', [ElectronicsController::class, 'handOver'])->whereUuid('id');

<?php

use Illuminate\Support\Facades\Route;
use Modules\Fashion\Http\Api\FashionController;

// Included by routes/api.php inside the till API group (device token, signed-in person), so its middleware applies.

// Fashion: alteration jobs.
Route::get('alterations', [FashionController::class, 'index']);
Route::post('alterations', [FashionController::class, 'open']);
Route::post('alterations/{id}/status', [FashionController::class, 'status'])->whereUuid('id');
Route::post('alterations/{id}/hand-over', [FashionController::class, 'handOver'])->whereUuid('id');

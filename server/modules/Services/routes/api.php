<?php

use Illuminate\Support\Facades\Route;
use Modules\Services\Http\Api\ServicesController;

// Included by routes/api.php inside the till API group (device token, signed-in person), so its middleware applies.

// Services: appointments by staff member and a customer's prepaid passes (the module must be on at the branch).
Route::prefix('services')->group(function () {
    Route::get('appointments', [ServicesController::class, 'day']);
    Route::post('appointments', [ServicesController::class, 'book']);
    Route::post('appointments/{id}', [ServicesController::class, 'book'])->whereUuid('id');
    Route::post('appointments/{id}/status', [ServicesController::class, 'status'])->whereUuid('id');
    Route::get('passes', [ServicesController::class, 'passes']);
});

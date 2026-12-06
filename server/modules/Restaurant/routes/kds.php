<?php

use Illuminate\Support\Facades\Route;
use Modules\Restaurant\Http\Api\RestaurantController;

// Included by routes/api.php inside the kitchen screen group (the enrolled kitchen device itself; no person signs in).
// Polled every few seconds.

Route::get('tickets', [RestaurantController::class, 'tickets']);
Route::post('bump', [RestaurantController::class, 'bump']);
Route::get('products', [RestaurantController::class, 'kdsProducts']);
Route::post('waste', [RestaurantController::class, 'kdsWaste'])->middleware('throttle:pos-login'); // a PIN is checked

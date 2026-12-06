<?php

use Illuminate\Support\Facades\Route;
use Modules\Restaurant\Http\Api\RestaurantController;

// Included by routes/api.php inside the till API group (device token, signed-in person), so its middleware applies.

// Restaurant: bills shared by tills and waiter tablets (the module must be on at the branch).
Route::prefix('restaurant')->group(function () {
    Route::get('floor', [RestaurantController::class, 'floor']);
    Route::post('orders', [RestaurantController::class, 'open']);
    Route::get('orders/{id}', [RestaurantController::class, 'show'])->whereUuid('id');
    Route::post('orders/{id}/items', [RestaurantController::class, 'addItems'])->whereUuid('id');
    Route::post('orders/{id}/fire', [RestaurantController::class, 'fire'])->whereUuid('id');
    Route::post('orders/{id}/void', [RestaurantController::class, 'void'])->whereUuid('id');
    Route::post('orders/{id}/serve', [RestaurantController::class, 'serve'])->whereUuid('id');
    Route::post('orders/{id}/move', [RestaurantController::class, 'move'])->whereUuid('id');
    Route::post('orders/{id}/close', [RestaurantController::class, 'close'])->whereUuid('id');
    Route::get('reservations', [RestaurantController::class, 'reservations']);
    Route::post('reservations', [RestaurantController::class, 'book']);
    Route::post('reservations/{id}', [RestaurantController::class, 'book'])->whereUuid('id');
    Route::post('reservations/{id}/deposit', [RestaurantController::class, 'deposit'])->whereUuid('id');
    Route::post('reservations/{id}/refund', [RestaurantController::class, 'refund'])->whereUuid('id');
    Route::post('reservations/{id}/seat', [RestaurantController::class, 'seat'])->whereUuid('id');
    Route::post('reservations/{id}/no-show', [RestaurantController::class, 'noShow'])->whereUuid('id');
    Route::post('reservations/{id}/cancel', [RestaurantController::class, 'cancelBooking'])->whereUuid('id');
    Route::post('waste', [RestaurantController::class, 'recordWaste']);
});

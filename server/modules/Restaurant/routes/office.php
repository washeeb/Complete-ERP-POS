<?php

use Illuminate\Support\Facades\Route;
use Modules\Restaurant\Http\RestaurantController;

// Included by routes/web.php inside the back office API group (/office-api: signed in, two-step sign-in), so its middleware applies.

// Restaurant (new look, part 30): bookings, bills, floor plan, kitchen stations, modifiers, tips & voids.
Route::get('restaurant/bookings', [RestaurantController::class, 'bookings']);
Route::get('restaurant/bookings/form', [RestaurantController::class, 'bookingForm']);
Route::post('restaurant/bookings/{id?}', [RestaurantController::class, 'bookingSave'])->whereUuid('id');
Route::post('restaurant/bookings/{id}/action', [RestaurantController::class, 'bookingAction'])->whereUuid('id');
Route::get('restaurant/bills', [RestaurantController::class, 'bills']);
Route::get('restaurant/bills/{id}', [RestaurantController::class, 'bill'])->whereUuid('id');
Route::get('restaurant/tables', [RestaurantController::class, 'tables']);
Route::post('restaurant/tables/{id?}', [RestaurantController::class, 'tableSave'])->whereUuid('id');
Route::get('restaurant/stations', [RestaurantController::class, 'stations']);
Route::post('restaurant/stations/{id?}', [RestaurantController::class, 'stationSave'])->whereUuid('id');
Route::get('restaurant/modifiers', [RestaurantController::class, 'modifiers']);
Route::get('restaurant/modifiers/products', [RestaurantController::class, 'modifierProducts']);
Route::post('restaurant/modifiers/{id?}', [RestaurantController::class, 'modifierSave'])->whereUuid('id');
Route::post('restaurant/archive', [RestaurantController::class, 'archive']);
Route::get('restaurant/tips-voids', [RestaurantController::class, 'report']);
Route::get('restaurant/tips-voids/detail', [RestaurantController::class, 'reportDetail']);
Route::get('restaurant/tips-voids/detail/export', [RestaurantController::class, 'reportDetailExport']);

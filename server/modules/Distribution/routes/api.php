<?php

use Illuminate\Support\Facades\Route;
use Modules\Distribution\Http\Api\VanController;

// Included by routes/api.php inside the till API group (device token, signed-in person), so its middleware applies.

// Distribution: the van's day (route, target), visits and orders taken on the road.
Route::prefix('van')->group(function () {
    Route::get('today', [VanController::class, 'show']);
    Route::post('visits', [VanController::class, 'visit']);
    Route::post('orders', [VanController::class, 'order']);
});

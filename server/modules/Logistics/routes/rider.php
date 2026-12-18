<?php

use Illuminate\Support\Facades\Route;
use Modules\Logistics\Http\RiderController;

// The delivery rider's phone (routes/api.php includes this inside its rider group: a person signed in on an enrolled rider's phone).
Route::get('day', [RiderController::class, 'day']);
Route::post('fuel', [RiderController::class, 'fuel']);
Route::post('position', [RiderController::class, 'position']);
Route::post('logout', [RiderController::class, 'logout']);
Route::post('runs/{id}/start', [RiderController::class, 'start'])->whereUuid('id');
Route::post('jobs/{id}/deliver', [RiderController::class, 'deliver'])->whereUuid('id');
Route::post('jobs/{id}/fail', [RiderController::class, 'fail'])->whereUuid('id');

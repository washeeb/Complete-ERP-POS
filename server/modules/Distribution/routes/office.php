<?php

use Illuminate\Support\Facades\Route;
use Modules\Distribution\Http\DistributionController;

// Included by routes/web.php inside the back office API group (/office-api: signed in, two-step sign-in), so its middleware applies.

Route::get('distribution/vans', [DistributionController::class, 'vans']);
Route::get('distribution/units', [DistributionController::class, 'units']);
Route::post('distribution/vans/{id?}', [DistributionController::class, 'vanSave'])->whereUuid('id');
Route::post('distribution/vans/{id}/action', [DistributionController::class, 'vanAction'])->whereUuid('id');
Route::get('distribution/settlements', [DistributionController::class, 'settlements']);
Route::get('distribution/settlements/{id}', [DistributionController::class, 'settlement'])->whereUuid('id');
Route::post('distribution/settlements/{id}/action', [DistributionController::class, 'settlementAction'])->whereUuid('id');
Route::get('distribution/settlements/{id}/sheet', [DistributionController::class, 'sheet'])->whereUuid('id');
Route::get('distribution/routes', [DistributionController::class, 'routes']);
Route::get('distribution/customers', [DistributionController::class, 'customers']);
Route::post('distribution/routes/{id?}', [DistributionController::class, 'routeSave'])->whereUuid('id');
Route::post('distribution/archive', [DistributionController::class, 'archive']);
Route::get('distribution/visits', [DistributionController::class, 'visits']);
Route::get('distribution/targets', [DistributionController::class, 'targets']);
Route::post('distribution/targets', [DistributionController::class, 'targetSave']);
Route::get('distribution/performance', [DistributionController::class, 'performance']);
Route::get('distribution/performance/detail', [DistributionController::class, 'performanceDetail']);
Route::get('distribution/performance/detail/export', [DistributionController::class, 'performanceDetailExport']);

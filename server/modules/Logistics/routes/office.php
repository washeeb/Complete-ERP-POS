<?php

use Illuminate\Support\Facades\Route;
use Modules\Logistics\Http\LogisticsController;

// Included by routes/web.php inside the back office API group (/office-api: signed in, two-step sign-in), so its middleware applies.

Route::get('logistics/board', [LogisticsController::class, 'board']);
Route::get('logistics/notes', [LogisticsController::class, 'notes']);
Route::get('logistics/jobs', [LogisticsController::class, 'jobs']);
Route::post('logistics/jobs', [LogisticsController::class, 'jobSave']);
Route::get('logistics/jobs/{id}', [LogisticsController::class, 'job'])->whereUuid('id');
Route::get('logistics/jobs/{id}/proof/{kind}', [LogisticsController::class, 'proof'])->whereUuid('id')->whereIn('kind', ['photo', 'signature']);
Route::post('logistics/jobs/{id}/action', [LogisticsController::class, 'jobAction'])->whereUuid('id');
Route::get('logistics/runs', [LogisticsController::class, 'runs']);
Route::post('logistics/runs/{id?}', [LogisticsController::class, 'runSave'])->whereUuid('id');
Route::post('logistics/runs/{id}/action', [LogisticsController::class, 'runAction'])->whereUuid('id');
Route::get('logistics/zones', [LogisticsController::class, 'zones']);
Route::post('logistics/slots/{id?}', [LogisticsController::class, 'slotSave'])->whereUuid('id');
Route::post('logistics/zones/{id?}', [LogisticsController::class, 'zoneSave'])->whereUuid('id');
Route::post('logistics/zones/{id}/archive', [LogisticsController::class, 'zoneArchive'])->whereUuid('id');

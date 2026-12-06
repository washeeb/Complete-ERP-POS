<?php

use Illuminate\Support\Facades\Route;
use Modules\Fashion\Http\FashionController;

// Included by routes/web.php inside the back office API group (/office-api: signed in, two-step sign-in), so its middleware applies.

Route::get('fashion/styles', [FashionController::class, 'styles']);
Route::get('fashion/styles/form', [FashionController::class, 'styleForm']);
Route::post('fashion/styles', [FashionController::class, 'styleSave']);
Route::get('fashion/styles/{id}', [FashionController::class, 'style'])->whereUuid('id');
Route::get('fashion/styles/{id}/form', [FashionController::class, 'styleForm'])->whereUuid('id');
Route::post('fashion/styles/{id}', [FashionController::class, 'styleSave'])->whereUuid('id');
Route::post('fashion/styles/{id}/action', [FashionController::class, 'styleAction'])->whereUuid('id');
Route::post('fashion/styles/{id}/archive', [FashionController::class, 'styleArchive'])->whereUuid('id');
Route::get('fashion/alterations', [FashionController::class, 'alterations']);
Route::post('fashion/alterations', [FashionController::class, 'alterationStore']);
Route::post('fashion/alterations/{id}/action', [FashionController::class, 'alterationAction'])->whereUuid('id');
Route::get('fashion/report', [FashionController::class, 'report']);
Route::post('fashion/report/settle', [FashionController::class, 'settle']);

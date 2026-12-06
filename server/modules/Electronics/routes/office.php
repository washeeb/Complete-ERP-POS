<?php

use Illuminate\Support\Facades\Route;
use Modules\Electronics\Http\ElectronicsController;

// Included by routes/web.php inside the back office API group (/office-api: signed in, two-step sign-in), so its middleware applies.

Route::get('electronics/repairs', [ElectronicsController::class, 'repairs']);
Route::post('electronics/repairs', [ElectronicsController::class, 'repairStore']);
Route::get('electronics/repairs/{id}', [ElectronicsController::class, 'repair'])->whereUuid('id');
Route::post('electronics/repairs/{id}/action', [ElectronicsController::class, 'repairAction'])->whereUuid('id');
Route::get('electronics/units', [ElectronicsController::class, 'units']);
Route::get('electronics/suppliers', [ElectronicsController::class, 'suppliers']);
Route::get('electronics/serials', [ElectronicsController::class, 'serials']);
Route::get('electronics/serials/{id}', [ElectronicsController::class, 'serial'])->whereUuid('id');
Route::get('electronics/serial-products', [ElectronicsController::class, 'serialProducts']);
Route::post('electronics/serials/register', [ElectronicsController::class, 'register']);

<?php

// Manufacturing in the back office (ModuleParts::routes('office'), inside the office-api group of routes/web.php):
// work orders, bills of materials, production planning, work centres.

use Illuminate\Support\Facades\Route;
use Modules\Manufacturing\Http\ManufacturingController;

Route::get('manufacturing/orders', [ManufacturingController::class, 'orders']);
Route::get('manufacturing/orders/form', [ManufacturingController::class, 'orderForm']);
Route::get('manufacturing/customer-orders', [ManufacturingController::class, 'customerOrders']);
Route::post('manufacturing/orders', [ManufacturingController::class, 'orderStore']);
Route::get('manufacturing/orders/{id}', [ManufacturingController::class, 'order'])->whereUuid('id');
Route::post('manufacturing/orders/{id}/action', [ManufacturingController::class, 'orderAction'])->whereUuid('id');
Route::get('manufacturing/orders/{id}/card', [ManufacturingController::class, 'card'])->whereUuid('id');
Route::get('manufacturing/boms', [ManufacturingController::class, 'boms']);
Route::get('manufacturing/boms/form', [ManufacturingController::class, 'bomForm']);
Route::get('manufacturing/products', [ManufacturingController::class, 'products']);
Route::get('manufacturing/units', [ManufacturingController::class, 'units']);
Route::post('manufacturing/boms', [ManufacturingController::class, 'bomSave']);
Route::get('manufacturing/boms/{id}', [ManufacturingController::class, 'bom'])->whereUuid('id');
Route::get('manufacturing/boms/{id}/form', [ManufacturingController::class, 'bomForm'])->whereUuid('id');
Route::post('manufacturing/boms/{id}', [ManufacturingController::class, 'bomSave'])->whereUuid('id');
Route::post('manufacturing/boms/{id}/action', [ManufacturingController::class, 'bomAction'])->whereUuid('id');
Route::get('manufacturing/planning', [ManufacturingController::class, 'planning']);
Route::post('manufacturing/planning', [ManufacturingController::class, 'plan']);
Route::get('manufacturing/centres', [ManufacturingController::class, 'centres']);
Route::post('manufacturing/centres/{id?}', [ManufacturingController::class, 'centreSave'])->whereUuid('id');
Route::post('manufacturing/centres/{id}/archive', [ManufacturingController::class, 'centreArchive'])->whereUuid('id');

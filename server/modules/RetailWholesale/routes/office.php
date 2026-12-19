<?php

use Illuminate\Support\Facades\Route;
use Modules\RetailWholesale\Http\PickController;
use Modules\RetailWholesale\Http\RebateController;
use Modules\RetailWholesale\Http\TradeController;

// Included by routes/web.php inside the back office API group (/office-api: signed in, two-step sign-in), so its middleware applies.

Route::get('wholesale/accounts', [TradeController::class, 'accounts']);
Route::get('wholesale/customers', [TradeController::class, 'customers']);
Route::get('wholesale/products', [TradeController::class, 'products']);
Route::post('wholesale/accounts', [TradeController::class, 'accountSave']);
Route::post('wholesale/statements', [TradeController::class, 'statements']);
Route::get('wholesale/accounts/{id}/portal', [TradeController::class, 'portal'])->whereUuid('id');
Route::post('wholesale/accounts/{id}/portal', [TradeController::class, 'portalSave'])->whereUuid('id');
Route::post('wholesale/accounts/{id}/people/{person?}', [TradeController::class, 'personSave'])->whereUuid(['id', 'person']);
Route::post('wholesale/accounts/{id}/people/{person}/{action}', [TradeController::class, 'personAction'])->whereUuid(['id', 'person'])->whereIn('action', ['invite', 'remove']);
Route::get('wholesale/terms', [TradeController::class, 'terms']);
Route::post('wholesale/tiers/{id?}', [TradeController::class, 'tierSave'])->whereUuid('id');
Route::post('wholesale/deals/{id?}', [TradeController::class, 'dealSave'])->whereUuid('id');
Route::post('wholesale/{what}/{id}/archive', [TradeController::class, 'archive'])->whereIn('what', ['accounts', 'tiers', 'deals'])->whereUuid('id');
Route::get('wholesale/picking', [PickController::class, 'index']);
Route::post('wholesale/pick-lists', [PickController::class, 'create']);
Route::get('wholesale/pick-lists/{id}', [PickController::class, 'show'])->whereUuid('id');
Route::post('wholesale/pick-lists/{id}', [PickController::class, 'action'])->whereUuid('id');
Route::get('wholesale/backorders', [PickController::class, 'backorders']);
Route::get('wholesale/rebates', [RebateController::class, 'index']);
Route::post('wholesale/rebates/{id}', [RebateController::class, 'action'])->whereUuid('id');
Route::get('wholesale/rebate-schemes', [RebateController::class, 'schemes']);
Route::post('wholesale/rebate-schemes/{id?}', [RebateController::class, 'schemeSave'])->whereUuid('id');
Route::post('wholesale/rebate-schemes/{id}/work-out', [RebateController::class, 'workOut'])->whereUuid('id');
Route::post('wholesale/rebate-schemes/{id}/archive', [RebateController::class, 'archive'])->whereUuid('id');

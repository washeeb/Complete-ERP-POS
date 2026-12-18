<?php

use Illuminate\Support\Facades\Route;
use Modules\RetailWholesale\Http\TradeController;

// Included by routes/web.php inside the back office API group (/office-api: signed in, two-step sign-in), so its middleware applies.

Route::get('wholesale/accounts', [TradeController::class, 'accounts']);
Route::get('wholesale/customers', [TradeController::class, 'customers']);
Route::get('wholesale/products', [TradeController::class, 'products']);
Route::post('wholesale/accounts', [TradeController::class, 'accountSave']);
Route::get('wholesale/terms', [TradeController::class, 'terms']);
Route::post('wholesale/tiers/{id?}', [TradeController::class, 'tierSave'])->whereUuid('id');
Route::post('wholesale/deals/{id?}', [TradeController::class, 'dealSave'])->whereUuid('id');
Route::post('wholesale/{what}/{id}/archive', [TradeController::class, 'archive'])->whereIn('what', ['accounts', 'tiers', 'deals'])->whereUuid('id');

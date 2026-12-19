<?php

use Illuminate\Support\Facades\Route;
use Modules\RetailWholesale\Http\PortalController;

// The trade portal (paid add-on trade_portal): routes/web.php includes this inside its group for customer pages. People
// sign in with a code sent to them; the controller answers 404 where the portal is not licensed.

Route::prefix('trade/{slug}')->where(['slug' => '[a-z0-9-]+'])->name('trade.')->group(function () {
    Route::get('/', [PortalController::class, 'home'])->name('home');
    Route::post('sign-in', [PortalController::class, 'signIn'])->name('sign-in')->middleware('throttle:10,1,trade-sign-in');
    Route::post('code', [PortalController::class, 'code'])->name('code')->middleware('throttle:10,1,trade-code');
    Route::post('sign-out', [PortalController::class, 'signOut'])->name('sign-out');
    Route::get('order', [PortalController::class, 'catalogue'])->name('catalogue');
    Route::post('basket', [PortalController::class, 'put'])->name('put');
    Route::get('basket', [PortalController::class, 'basket'])->name('basket');
    Route::post('place', [PortalController::class, 'place'])->name('place')->middleware('throttle:10,1,trade-place');
    Route::get('orders', [PortalController::class, 'orders'])->name('orders');
    Route::get('orders/{id}', [PortalController::class, 'order'])->name('order')->whereUuid('id');
    Route::post('orders/{id}/again', [PortalController::class, 'again'])->name('again')->whereUuid('id');
    Route::get('orders/{id}/print', [PortalController::class, 'orderPrint'])->name('order-print')->whereUuid('id');
    Route::get('invoices/{id}', [PortalController::class, 'invoice'])->name('invoice')->whereUuid('id');
    Route::get('deliveries/{id}', [PortalController::class, 'delivery'])->name('delivery')->whereUuid('id');
    Route::get('account', [PortalController::class, 'account'])->name('account');
    Route::post('pay', [PortalController::class, 'pay'])->name('pay')->middleware('throttle:6,1,trade-pay');
    Route::get('pay/{id}', [PortalController::class, 'payment'])->name('payment')->whereUuid('id');
});

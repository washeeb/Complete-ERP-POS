<?php

use Illuminate\Support\Facades\Route;
use Modules\Logistics\Http\TrackingController;

// The customer's delivery page (routes/web.php includes this inside its group for private links; nobody signs in).
Route::get('track/{token}', [TrackingController::class, 'show'])->name('delivery.track')->where('token', '[A-Za-z0-9]{20}');

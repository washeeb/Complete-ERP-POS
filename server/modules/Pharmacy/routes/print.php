<?php

use Illuminate\Support\Facades\Route;
use Modules\Pharmacy\Http\PharmacyPrintController;

// Included by routes/web.php inside the printouts group (/print, signed in, named print.*), so its middleware applies.

Route::get('controlled-register', [PharmacyPrintController::class, 'controlledRegister'])->name('controlled-register');
Route::get('nhis-claims.csv', [PharmacyPrintController::class, 'nhisClaims'])->name('nhis-claims');
Route::get('nhis-claim/{claim}.csv', [PharmacyPrintController::class, 'nhisClaim'])->name('nhis-claim')->whereUuid('claim');

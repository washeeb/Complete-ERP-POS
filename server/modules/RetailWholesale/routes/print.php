<?php

use Illuminate\Support\Facades\Route;
use Modules\RetailWholesale\Http\PickPrintController;

// Included by routes/web.php inside the printouts group (/print, signed in, named print.*), so its middleware applies.

Route::get('pick-list/{id}', [PickPrintController::class, 'sheet'])->name('pick-list')->whereUuid('id');
Route::get('pick-list/{id}/labels', [PickPrintController::class, 'labels'])->name('pick-labels')->whereUuid('id');

<?php

use App\Http\Controllers\ClockDeviceController;
use Illuminate\Support\Facades\Route;

/*
 * Clock-in devices (paid add-on). ZKTeco and lookalikes call a fixed path, /iclock/…, on the address and port typed in
 * their "cloud server" menu, so these sit at the root, without sessions or cookies.
 */
Route::match(['get', 'post'], 'iclock/cdata', [ClockDeviceController::class, 'zkData'])->middleware('throttle:clock');
Route::match(['get', 'post'], 'iclock/cdata.aspx', [ClockDeviceController::class, 'zkData'])->middleware('throttle:clock');
Route::get('iclock/getrequest', [ClockDeviceController::class, 'zkCommands'])->middleware('throttle:clock');
Route::get('iclock/getrequest.aspx', [ClockDeviceController::class, 'zkCommands'])->middleware('throttle:clock');
Route::post('iclock/devicecmd', [ClockDeviceController::class, 'zkCommandDone'])->middleware('throttle:clock');

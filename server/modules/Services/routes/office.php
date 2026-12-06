<?php

use Illuminate\Support\Facades\Route;
use Modules\Services\Http\ServicesController;

// Included by routes/web.php inside the back office API group (/office-api: signed in, two-step sign-in), so its middleware applies.

Route::get('services/calendar', [ServicesController::class, 'calendar']);
Route::get('services/appointments', [ServicesController::class, 'appointments']);
Route::get('services/appointments/form', [ServicesController::class, 'bookingForm']);
Route::get('services/staff', [ServicesController::class, 'staff']);
Route::get('services/customers', [ServicesController::class, 'customers']);
Route::post('services/appointments', [ServicesController::class, 'book']);
Route::post('services/appointments/{id}/action', [ServicesController::class, 'appointmentAction'])->whereUuid('id');
Route::get('services/passes', [ServicesController::class, 'passes']);
Route::get('services/passes/{id}', [ServicesController::class, 'passHistory'])->whereUuid('id');
Route::post('services/passes/{id}/void', [ServicesController::class, 'passVoid'])->whereUuid('id');
Route::get('services/memberships', [ServicesController::class, 'memberships']);
Route::post('services/memberships', [ServicesController::class, 'enrol']);
Route::post('services/memberships/{id}/action', [ServicesController::class, 'membershipAction'])->whereUuid('id');
Route::get('services/plans', [ServicesController::class, 'plans']);
Route::post('services/plans', [ServicesController::class, 'planSave']);
Route::post('services/plans/{id}', [ServicesController::class, 'planSave'])->whereUuid('id');
Route::post('services/plans/{id}/archive', [ServicesController::class, 'planArchive'])->whereUuid('id');
Route::get('services/commissions', [ServicesController::class, 'commissions']);
Route::get('services/keys', [ServicesController::class, 'keys']);
Route::post('services/keys', [ServicesController::class, 'keysLoad']);
Route::post('services/keys/owed', [ServicesController::class, 'keysOwed']);
Route::get('services/keys/{id}', [ServicesController::class, 'keyShow'])->whereUuid('id');
Route::post('services/keys/{id}/void', [ServicesController::class, 'keyVoid'])->whereUuid('id');

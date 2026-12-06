<?php

use Illuminate\Support\Facades\Route;
use Modules\Pharmacy\Http\HealthChecksController;
use Modules\Pharmacy\Http\PharmacyClaimsController;
use Modules\Pharmacy\Http\PharmacyController;

// Included by routes/web.php inside the back office API group (/office-api: signed in, two-step sign-in), so its middleware applies.

// Pharmacy (new look): prescriptions, refill reminders, drug interactions, the controlled-drug register, NHIS claims,
// medicine sales to sign off.
Route::get('prescriptions', [PharmacyController::class, 'prescriptions']);
Route::get('prescriptions/{prescription}', [PharmacyController::class, 'prescription'])->whereUuid('prescription');
Route::get('refill-reminders', [PharmacyController::class, 'reminders']);
Route::post('refill-reminders/{reminder}/{step}', [PharmacyController::class, 'reminder'])->whereUuid('reminder')->whereIn('step', ['send', 'cancel']);
Route::get('drug-interactions', [PharmacyController::class, 'interactions']);
Route::post('drug-interactions', [PharmacyController::class, 'saveInteraction']);
Route::post('drug-interactions/starter', [PharmacyController::class, 'starter']);
Route::post('drug-interactions/{interaction}', [PharmacyController::class, 'saveInteraction'])->whereUuid('interaction');
Route::get('controlled-drug-register', [PharmacyController::class, 'register']);
Route::get('nhis-claims', [PharmacyClaimsController::class, 'claims']);
Route::get('nhis-claims/unclaimed', [PharmacyClaimsController::class, 'unclaimed']);
Route::post('nhis-claims', [PharmacyClaimsController::class, 'prepare']);
Route::get('nhis-claims/{claim}', [PharmacyClaimsController::class, 'claim'])->whereUuid('claim');
Route::post('nhis-claims/{claim}/{step}', [PharmacyClaimsController::class, 'step'])->whereUuid('claim')->whereIn('step', ['submit', 'settle', 'withdraw']);
Route::get('medicine-signoffs', [PharmacyClaimsController::class, 'signoffs']);
Route::get('medicine-signoffs/csv', [PharmacyClaimsController::class, 'signoffsCsv']);
Route::post('medicine-signoffs', [PharmacyClaimsController::class, 'sign']);

// Pharmacy → Health checks (the counter): readings, Record a reading, Add a fee service.
Route::get('health-checks', [HealthChecksController::class, 'readings']);
Route::get('health-checks/form', [HealthChecksController::class, 'readingForm']);
Route::get('health-checks/patients', [HealthChecksController::class, 'patients']);
Route::post('health-checks', [HealthChecksController::class, 'record']);
Route::post('health-checks/service', [HealthChecksController::class, 'addService']);

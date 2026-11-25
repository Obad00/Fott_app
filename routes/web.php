<?php

use App\Http\Controllers\ClientSpaceController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LogoutController;
use App\Http\Controllers\Office\AssignmentController;
use App\Http\Controllers\Office\PaymentController;
use App\Http\Controllers\Office\TodayController;
use App\Http\Controllers\PickupController;
use App\Http\Controllers\RecoverController;
use App\Http\Controllers\SignupController;
use App\Http\Controllers\StaffAuthController;
use Illuminate\Support\Facades\Route;

// Public (un client déjà connecté est renvoyé vers /client)
Route::middleware('guest:client')->group(function () {
    Route::get('/', HomeController::class)->name('home');
    Route::post('/abonnement', SignupController::class)->middleware('throttle:signup');
    Route::get('/retrouver', [RecoverController::class, 'show']);
    Route::post('/retrouver', [RecoverController::class, 'requestCode']);
    Route::post('/retrouver/code', [RecoverController::class, 'verify']);
});
Route::get('/conditions', [HomeController::class, 'conditions']);
Route::post('/deconnexion', LogoutController::class);

// Espace client
Route::middleware('auth:client')->prefix('client')->group(function () {
    Route::get('/', [ClientSpaceController::class, 'show']);
    Route::get('/etat', [ClientSpaceController::class, 'state']);
    Route::get('/collecte', [PickupController::class, 'create']);
    Route::post('/collecte', [PickupController::class, 'store']);
    Route::post('/annuler/{cycle}', [PickupController::class, 'cancel'])->whereNumber('cycle');
    Route::post('/probleme', [ClientSpaceController::class, 'reportIncident']);
    Route::post('/infos', [ClientSpaceController::class, 'updateInfo']);
});

// Bureau : connexion (adresse jamais liée côté client, jamais indexée)
Route::middleware(['guest:staff', 'noindex'])->group(function () {
    Route::get('/bureau', [StaffAuthController::class, 'show']);
    Route::post('/bureau', [StaffAuthController::class, 'login']);
});

// Bureau : Administrateur et Coordinateur (Réglages et équipe : manage-settings, LOT 3)
Route::middleware(['auth:staff', 'staff.active', 'can:use-office', 'noindex'])->prefix('coord')->group(function () {
    Route::get('/', [TodayController::class, 'show']);
    Route::get('/etat', [TodayController::class, 'state']);
    Route::post('/client/{client}/paiement', [PaymentController::class, 'store'])->whereNumber('client');
    Route::post('/cycle/{cycle}/livreur', [AssignmentController::class, 'one'])->whereNumber('cycle');
    Route::post('/collectes/attribuer', [AssignmentController::class, 'many']);
});

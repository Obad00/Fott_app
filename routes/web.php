<?php

use App\Http\Controllers\ClientSpaceController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LogoutController;
use App\Http\Controllers\PickupController;
use App\Http\Controllers\RecoverController;
use App\Http\Controllers\SignupController;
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

// LOT 2 : /bureau (connexion, jamais lié côté client) et /coord…

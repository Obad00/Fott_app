<?php

use App\Http\Controllers\ClientAuthController;
use App\Http\Controllers\ClientProfileController;
use App\Http\Controllers\ClientSpaceController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LogoutController;
use App\Http\Controllers\Office\AssignmentController;
use App\Http\Controllers\Office\ClientController;
use App\Http\Controllers\Office\CourierController;
use App\Http\Controllers\Office\CycleController;
use App\Http\Controllers\Office\IncidentController;
use App\Http\Controllers\Office\JournalController;
use App\Http\Controllers\Office\OveragePaymentController;
use App\Http\Controllers\Office\PartnerController;
use App\Http\Controllers\Office\PaymentController;
use App\Http\Controllers\Office\ProfileController;
use App\Http\Controllers\Office\SettingsController;
use App\Http\Controllers\Office\TodayController;
use App\Http\Controllers\Office\TrackingController;
use App\Http\Controllers\PickupController;
use App\Http\Controllers\SignupController;
use App\Http\Controllers\StaffAuthController;
use Illuminate\Support\Facades\Route;

// Public (un client déjà connecté est renvoyé vers /client)
Route::middleware('guest:client')->group(function () {
    Route::get('/', HomeController::class)->name('home');
    Route::post('/abonnement', SignupController::class)->middleware('throttle:signup');
    Route::get('/connexion', [ClientAuthController::class, 'show']);
    Route::post('/connexion', [ClientAuthController::class, 'login']);
    Route::get('/paiement', [ClientAuthController::class, 'payment']);
    // Ancienne adresse « Retrouver mon espace » (code à 6 chiffres, désactivé pour l'instant).
    Route::permanentRedirect('/retrouver', '/connexion');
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
    Route::get('/profil', [ClientProfileController::class, 'show']);
    Route::post('/profil/mot-de-passe', [ClientProfileController::class, 'password']);
});

// Bureau : connexion (adresse jamais liée côté client, jamais indexée)
Route::middleware(['guest:staff', 'noindex'])->group(function () {
    Route::get('/bureau', [StaffAuthController::class, 'show']);
    Route::post('/bureau', [StaffAuthController::class, 'login']);
});

// Bureau : Administrateur et Coordinateur (Réglages et équipe : manage-settings, LOT 3)
Route::middleware(['auth:staff', 'auth.session', 'staff.active', 'can:use-office', 'noindex'])->prefix('coord')->group(function () {
    Route::get('/', [TodayController::class, 'show']);
    Route::get('/etat', [TodayController::class, 'state']);
    Route::get('/profil', [ProfileController::class, 'show']);
    Route::post('/profil', [ProfileController::class, 'update']);
    Route::post('/profil/mot-de-passe', [ProfileController::class, 'password']);
    Route::post('/client/{client}/paiement', [PaymentController::class, 'store'])->whereNumber('client');
    Route::post('/cycle/{cycle}/livreur', [AssignmentController::class, 'one'])->whereNumber('cycle');
    Route::post('/collectes/attribuer', [AssignmentController::class, 'many']);

    // LOT 2b : suivi du linge
    Route::get('/suivi', [TrackingController::class, 'index']);
    Route::post('/suivi/etape', [TrackingController::class, 'advanceMany']);
    Route::get('/cycle/{cycle}', [CycleController::class, 'show'])->whereNumber('cycle');
    Route::post('/cycle/{cycle}/pesee', [CycleController::class, 'weigh'])->whereNumber('cycle');
    Route::post('/cycle/{cycle}/poids', [CycleController::class, 'correctWeight'])->whereNumber('cycle');
    Route::post('/cycle/{cycle}/etape', [CycleController::class, 'advance'])->whereNumber('cycle');
    Route::post('/cycle/{cycle}/statut', [CycleController::class, 'correctStep'])->whereNumber('cycle');
    Route::post('/cycle/{cycle}/appel', [CycleController::class, 'call'])->whereNumber('cycle');
    Route::post('/incident/{incident}/resoudre', [IncidentController::class, 'resolve'])->whereNumber('incident');
    Route::post('/paiement/{payment}/recu', [OveragePaymentController::class, 'store'])->whereNumber('payment');

    // LOT 3 : clients, livreurs, journal
    Route::get('/clients', [ClientController::class, 'index']);
    Route::get('/client/{client}', [ClientController::class, 'show'])->whereNumber('client')->name('coord.client');
    Route::post('/client/{client}/mot-de-passe', [ClientController::class, 'password'])->whereNumber('client');
    Route::post('/abonnement/{subscription}/statut', [ClientController::class, 'changeStatus'])->whereNumber('subscription');
    Route::post('/abonnement/{subscription}/fin', [ClientController::class, 'correctEnd'])->whereNumber('subscription')->middleware('can:manage-settings');
    Route::get('/livreurs', [CourierController::class, 'index']);
    Route::post('/livreurs', [CourierController::class, 'store']);
    Route::post('/livreur/{courier}/statut', [CourierController::class, 'status'])->whereNumber('courier');
    Route::get('/journal', [JournalController::class, 'index']);

    // Partenaires (code donné par le client à l'inscription) — Administrateur seulement
    Route::middleware('can:manage-settings')->prefix('partenaires')->group(function () {
        Route::get('/', [PartnerController::class, 'index']);
        Route::post('/', [PartnerController::class, 'save']);
        Route::post('/{partner}', [PartnerController::class, 'save'])->whereNumber('partner');
    });

    // LOT 3 : Réglages et équipe — Administrateur seulement
    Route::middleware('can:manage-settings')->prefix('reglages')->group(function () {
        Route::get('/', [SettingsController::class, 'show']);
        Route::post('/formule/{plan}', [SettingsController::class, 'plan'])->whereNumber('plan');
        Route::post('/regles', [SettingsController::class, 'rules']);
        Route::post('/quartier', [SettingsController::class, 'quartier']);
        Route::post('/blanchisserie', [SettingsController::class, 'laundry']);
        Route::post('/blanchisserie/{laundry}', [SettingsController::class, 'laundry'])->whereNumber('laundry');
        Route::post('/jour', [SettingsController::class, 'closedDay']);
        Route::post('/jour/{closedDay}/supprimer', [SettingsController::class, 'removeClosedDay'])->whereNumber('closedDay');
        Route::post('/equipe', [SettingsController::class, 'teamCreate']);
        Route::post('/equipe/{staff}', [SettingsController::class, 'teamUpdate'])->whereNumber('staff');
    });
});

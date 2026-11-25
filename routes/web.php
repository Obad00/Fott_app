<?php

use App\Http\Controllers\HomeController;
use Illuminate\Support\Facades\Route;

// Public
Route::get('/', HomeController::class)->name('home');

// LOT 1 : POST /abonnement, /retrouver, /conditions, /deconnexion, espace /client…
// LOT 2 : /bureau (connexion, jamais lié côté client) et /coord…

<?php

use App\Http\Middleware\EnsureActiveStaff;
use App\Http\Middleware\ForceHttps;
use App\Http\Middleware\NoIndex;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Invité : « Retrouver mon espace » côté client, connexion /bureau côté bureau.
        $middleware->redirectGuestsTo(fn (Request $request) => match (true) {
            $request->is('client', 'client/*') => '/retrouver',
            $request->is('coord', 'coord/*') => '/bureau',
            default => '/',
        });
        // Déjà connecté sur une page d'accueil : son espace.
        $middleware->redirectUsersTo(fn (Request $request) => $request->is('bureau') ? '/coord' : '/client');
        // Production : http → https (301) et HSTS. Proxy de l'hébergeur : TRUSTED_PROXIES (config/fott.php).
        $middleware->prepend(ForceHttps::class);
        $middleware->alias([
            'staff.active' => EnsureActiveStaff::class,
            'noindex' => NoIndex::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

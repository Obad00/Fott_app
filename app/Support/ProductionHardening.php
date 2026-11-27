<?php

namespace App\Support;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\URL;

/**
 * Réglages forcés en production, quoi que dise le .env (filet de sécurité) :
 * - APP_DEBUG désactivé (jamais de trace d'erreur affichée au public) ;
 * - liens générés en https ;
 * - cookies de session « Secure », « HttpOnly », SameSite=Lax.
 * La redirection http → https et l'en-tête HSTS : middleware App\Http\Middleware\ForceHttps.
 */
final class ProductionHardening
{
    public static function apply(Application $app): void
    {
        // Proxy de l'hébergeur : nécessaire pour que Laravel voie le https d'origine (sinon boucle de redirection).
        if ($proxies = config('fott.trusted_proxies')) {
            TrustProxies::at($proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }

        if (! $app->isProduction()) {
            return;
        }

        config([
            'app.debug' => false,
            'session.secure' => true,
            'session.http_only' => true,
            'session.same_site' => 'lax',
        ]);
        URL::forceScheme('https');
    }
}

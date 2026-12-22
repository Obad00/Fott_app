<?php

namespace App\Providers;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\ClosedDay;
use App\Models\Courier;
use App\Models\Cycle;
use App\Models\Incident;
use App\Models\Laundry;
use App\Models\Partner;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Quartier;
use App\Models\Setting;
use App\Models\Staff;
use App\Models\Subscription;
use App\Support\ProductionHardening;
use App\Support\Settings;
use App\Support\Throttle;
use Carbon\Carbon;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(Settings::class);
    }

    public function boot(): void
    {
        Carbon::setLocale('fr');

        // Production : debug coupé, https, cookies sécurisés (voir App\Support\ProductionHardening).
        ProductionHardening::apply($this->app);

        // En local et en test : erreur sur chargement paresseux (N+1), attribut inconnu ou non fillable.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Alias courts dans les colonnes *_type (journal, signalements). Les alias acteurs = App\Enums\ActorType.
        Relation::enforceMorphMap([
            'client' => Client::class,
            'livreur' => Courier::class,
            'staff' => Staff::class,
            'subscription' => Subscription::class,
            'payment' => Payment::class,
            'cycle' => Cycle::class,
            'incident' => Incident::class,
            'plan' => Plan::class,
            'laundry' => Laundry::class,
            'quartier' => Quartier::class,
            'partner' => Partner::class,
            'closed_day' => ClosedDay::class,
            'setting' => Setting::class,
            'audit_log' => AuditLog::class,
        ]);

        // POST /abonnement : par numéro (limite principale) et par IP (large, CGNAT). Voir App\Support\Throttle.
        RateLimiter::for('signup', fn (Request $request) => array_map(
            fn (array $l) => (new Limit($l['key'], $l['max'], $l['seconds']))->response(fn () => self::tooManySignups()),
            Throttle::limitsFor('signup', $request->string('phone')->toString(), $request->ip()),
        ));

        // Administrateur : tout. Coordinateur : tout sauf Réglages et équipe.
        Gate::define('manage-settings', fn ($user) => $user instanceof Staff && $user->active && $user->isAdmin());
        Gate::define('use-office', fn ($user) => $user instanceof Staff && $user->active);

        // Code de connexion en clair : bureau uniquement (V1, sans WhatsApp).
        Gate::define('read-login-code', fn ($user) => $user instanceof Staff && $user->active);
    }

    private static function tooManySignups(): RedirectResponse
    {
        return redirect('/#abonnement')->withInput()->withErrors([
            'throttle' => 'Trop d’essais en peu de temps. Réessayez dans quelques minutes ou appelez FOTT.',
        ]);
    }
}

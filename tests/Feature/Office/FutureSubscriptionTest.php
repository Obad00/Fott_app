<?php

namespace Tests\Feature\Office;

use App\Actions\ExpireSubscriptions;
use App\Actions\RenewSubscription;
use App\Enums\PaymentMethod;
use App\Enums\Periodicity;
use App\Enums\SubscriptionStatus;
use App\Models\Client;
use App\Models\Plan;
use App\Models\Subscription;
use App\Support\OfficeToday;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\FottFixtures;
use Tests\Concerns\OfficeFixtures;
use Tests\TestCase;

/**
 * Renouvellement anticipé : un abonnement payé qui n'a pas encore commencé est « actif »
 * avec un début dans le futur. C'est la date qui dit lequel est en cours.
 */
class FutureSubscriptionTest extends TestCase
{
    use FottFixtures, OfficeFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedSettings();
        $this->freezeWednesday(); // 25 nov. 2026
    }

    /** Client Essential commencé le 18 nov. (payé jusqu'au 17 déc.), renouvelé en Comfort annuel. */
    private function renewedClient(string $name = 'Ndeye Diallo'): Client
    {
        $client = $this->activeClient('2026-11-18', attrs: ['name' => $name]);
        app(RenewSubscription::class)->handle($this->coordinator(), $client, Plan::where('name', 'FOTT Comfort')->first(), Periodicity::Annual, 460800, PaymentMethod::Wave);

        return $client->fresh();
    }

    public function test_a_paid_renewal_that_has_not_started_is_active_with_a_future_start(): void
    {
        $client = $this->renewedClient();
        [$current, $next] = $client->subscriptions()->orderBy('id')->get()->all();

        $this->assertSame(SubscriptionStatus::Active, $next->status);
        $this->assertSame('2026-12-18', $next->starts_on->toDateString());
        $this->assertTrue($client->subscriptionOn()->is($current));
        $this->assertTrue($client->subscriptionOn(CarbonImmutable::parse('2026-12-18'))->is($next));
    }

    public function test_subscribers_counter_counts_distinct_clients(): void
    {
        $this->renewedClient();                 // 2 abonnements actifs, 1 client
        $this->activeClient('2026-11-20');      // 1 client
        $this->unpaidClient();                  // pas abonné

        $this->assertSame(3, Subscription::active()->count());
        $this->assertSame(2, app(OfficeToday::class)->kpis()['subscribers']);

        // Le jour où le renouvellement commence, le client compte toujours une seule fois.
        $this->travelTo(CarbonImmutable::parse('2026-12-18 09:00', 'Africa/Dakar'));
        $this->assertSame(2, app(OfficeToday::class)->kpis()['subscribers']);
    }

    public function test_expiry_only_expires_the_subscription_whose_end_has_passed(): void
    {
        $client = $this->renewedClient();
        [$current, $next] = $client->subscriptions()->orderBy('id')->get()->all();

        $this->assertSame(0, app(ExpireSubscriptions::class)->handle(), 'rien à expirer aujourd’hui');
        $this->assertSame(SubscriptionStatus::Active, $next->fresh()->status, 'celui qui commence n’est jamais expiré');

        $this->travelTo(CarbonImmutable::parse('2026-12-18 00:05', 'Africa/Dakar'));
        $this->assertSame(1, app(ExpireSubscriptions::class)->handle());
        $this->assertSame(SubscriptionStatus::Expired, $current->fresh()->status);
        $this->assertSame(SubscriptionStatus::Active, $next->fresh()->status);
        $this->assertTrue($client->fresh()->subscriptionOn()->is($next));
    }

    public function test_a_client_who_already_renewed_is_not_in_the_renewals_card(): void
    {
        $this->activeClient('2026-10-28', attrs: ['name' => 'Pas Renouvele']); // jusqu'au 27 nov.
        $renewed = $this->activeClient('2026-10-28', attrs: ['name' => 'Deja Renouvele']);
        app(RenewSubscription::class)->handle($this->coordinator(), $renewed, $this->essential(), Periodicity::Monthly, 16000, PaymentMethod::Wave);

        $names = fn () => app(OfficeToday::class)->renewals()->map(fn ($s) => $s->client->name)->all();
        $this->assertSame(['Pas Renouvele'], $names());

        // Même après l'expiration de l'ancien abonnement (dans la fenêtre des 7 jours).
        $this->travelTo(CarbonImmutable::parse('2026-11-29 09:00', 'Africa/Dakar'));
        app(ExpireSubscriptions::class)->handle();
        $this->assertSame(['Pas Renouvele'], $names());
    }

    public function test_client_space_shows_the_plan_of_each_period(): void
    {
        $client = $this->renewedClient();
        $this->actingAs($client, 'client');

        $this->get('/client')
            ->assertSee('FOTT Essential · 20 kg · 2 passages par mois')
            ->assertSee('0 kg sur 20')->assertSee('0 sur 2')
            ->assertSee('Payé jusqu’au ven. 17 déc.');

        $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00', 'Africa/Dakar'));
        app(ExpireSubscriptions::class)->handle();

        $this->get('/client')
            ->assertSee('FOTT Comfort · 60 kg · 4 passages par mois')
            ->assertSee('0 kg sur 60')->assertSee('0 sur 4')
            ->assertSee('Payé jusqu’au ven. 17 déc.')
            ->assertDontSee('FOTT Essential');
    }
}

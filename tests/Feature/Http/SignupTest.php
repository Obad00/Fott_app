<?php

namespace Tests\Feature\Http;

use App\Actions\ActivateSubscription;
use App\Enums\ActorType;
use App\Enums\PaymentMethod;
use App\Enums\Periodicity;
use App\Enums\SubscriptionStatus;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Partner;
use App\Models\Plan;
use App\Models\Quartier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\FottFixtures;
use Tests\TestCase;

class SignupTest extends TestCase
{
    use FottFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedSettings();
    }

    private function form(array $override = []): array
    {
        return $override + [
            'periodicity' => 'annuel',
            'plan_id' => Plan::where('name', 'FOTT Comfort')->value('id'),
            'name' => 'Awa Test',
            'phone' => '+221 77 555 44 33',
            'quartier' => 'Ngor',
            'address' => 'Villa 3, près de la mosquée',
            'lat' => '14.7466', 'lng' => '-17.5122',
            'password' => 'linge-propre', 'password_confirmation' => 'linge-propre',
        ];
    }

    public function test_signup_creates_client_and_unpaid_subscription_at_frozen_price(): void
    {
        $this->post('/abonnement', $this->form())->assertRedirect('/paiement');

        $client = Client::sole();
        $this->assertSame('221775554433', $client->phone);
        $this->assertSame('Ngor', $client->quartier->name);
        $sub = $client->subscriptions()->sole();
        $this->assertSame(SubscriptionStatus::Unpaid, $sub->status);
        $this->assertSame(Periodicity::Annual, $sub->periodicity);
        $this->assertSame(460800, $sub->price);
        $this->assertSame(PaymentMethod::Wave, $sub->preferred_method);
        $this->assertNull($sub->starts_on);
        $this->assertTrue(Hash::check('linge-propre', $client->password));
        $this->assertFalse(Auth::guard('client')->check(), 'pas d’espace client avant le paiement');
        $this->assertSame(ActorType::Client, AuditLog::where('action', 'Inscription client')->sole()->actor_type);
    }

    public function test_signup_shows_the_wave_payment_page(): void
    {
        $this->post('/abonnement', $this->form());

        $this->get('/paiement')->assertOk()
            ->assertSee('Payez <span class="amount">460'."\u{00A0}".'800 FCFA</span>', false)
            ->assertSee('href="https://pay.wave.com/m/M_sn_Ui_PWEw3C_I5/c/sn/"', false)
            ->assertSee('77 555 44 33')
            ->assertDontSee('Avec Orange Money');
        $this->get('/client')->assertRedirect('/connexion');
    }

    public function test_an_old_orange_money_choice_is_ignored_wave_only(): void
    {
        $this->post('/abonnement', $this->form(['pay_method' => 'orange_money']))->assertRedirect('/paiement');

        $this->assertSame(PaymentMethod::Wave, Client::sole()->subscriptions()->sole()->preferred_method);
        $this->get('/paiement')->assertDontSee('Orange Money');
    }

    public function test_password_is_required_and_must_be_confirmed(): void
    {
        $this->post('/abonnement', $this->form(['password' => 'court', 'password_confirmation' => 'court']))
            ->assertSessionHasErrors(['password' => 'Le mot de passe doit faire au moins 8 caractères.']);
        $this->post('/abonnement', $this->form(['password_confirmation' => 'autre-chose']))
            ->assertSessionHasErrors(['password' => 'Les deux mots de passe sont différents.']);
        $this->assertSame(0, Client::count());
    }

    public function test_client_stays_signed_in_for_twelve_months(): void
    {
        $this->post('/abonnement', $this->form());
        app(ActivateSubscription::class)->handle(Client::sole()->subscriptions()->sole(), null);

        $response = $this->post('/connexion', ['phone' => '77 555 44 33', 'password' => 'linge-propre'])->assertRedirect('/client');

        $this->assertSame(365 * 24 * 60, config('auth.guards.client.remember'));
        $cookie = collect($response->headers->getCookies())->first(fn ($c) => str_starts_with($c->getName(), 'remember_client_'));
        $this->assertNotNull($cookie, 'cookie « se souvenir de ce téléphone »');
        $this->assertEqualsWithDelta(now()->addDays(365)->timestamp, $cookie->getExpiresTime(), 120);
    }

    public function test_missing_fields_show_the_mockup_messages_in_order(): void
    {
        $this->from('/')->post('/abonnement', $this->form(['name' => '', 'phone' => '12', 'quartier' => '', 'address' => '']))
            ->assertRedirect('/');

        $page = $this->get('/');
        $this->assertMatchesRegularExpression('/class="field\s+bad\s*"/', $page->getContent());
        $page
            ->assertSeeInOrder([
                'flash flash-bad',
                'Écrivez votre prénom et votre nom.',
                'Écrivez un numéro valide, par exemple 77 123 45 67.',
                'Choisissez votre quartier.',
                'Écrivez votre adresse ou un repère.',
                '<form',
            ], false)
            ->assertSee('aria-invalid="true"', false);
        $this->assertSame(0, Client::count());
    }

    public function test_an_already_registered_number_does_not_create_a_duplicate(): void
    {
        $this->post('/abonnement', $this->form());

        $this->from('/')->post('/abonnement', $this->form(['phone' => '77 555 44 33', 'name' => 'Autre']))->assertRedirect('/');

        $this->assertSame(1, Client::count());
        $this->get('/')
            ->assertSee('Ce numéro est déjà inscrit. Connectez-vous avec votre numéro et votre mot de passe.')
            ->assertSee('<a href="/connexion">Me connecter</a>', false);
    }

    public function test_an_unserved_area_shows_the_fott_number(): void
    {
        Quartier::where('name', 'Ngor')->update(['served' => false]);

        $this->from('/')->post('/abonnement', $this->form())->assertRedirect('/');

        $this->get('/')->assertSee('Nous ne passons pas encore dans ce quartier. Appelez le 78 156 01 56.');
        $this->assertSame(0, Client::count());
    }

    public function test_a_plan_no_longer_on_sale_is_refused(): void
    {
        Plan::where('name', 'FOTT Comfort')->update(['on_sale' => false]);

        $this->post('/abonnement', $this->form())->assertSessionHasErrors(['plan_id' => 'Choisissez une formule.']);
    }

    public function test_signup_is_limited_to_three_attempts_per_number_per_ten_minutes(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->post('/abonnement', $this->form(['name' => '']));
        }

        $this->post('/abonnement', $this->form())->assertRedirect('/#abonnement')->assertSessionHasErrors('throttle');
        $this->assertSame(0, Client::count());

        // Un autre numéro, depuis la même IP (CGNAT), passe.
        $this->post('/abonnement', $this->form(['phone' => '76 111 22 33']))->assertRedirect('/paiement');

        // 10 minutes plus tard, le premier numéro peut réessayer.
        $this->travel(11)->minutes();
        $this->post('/abonnement', $this->form())->assertRedirect('/paiement');
    }

    public function test_signup_ip_limit_is_wide_ten_per_minute(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->post('/abonnement', $this->form(['name' => '', 'phone' => '77 000 10 '.str_pad((string) $i, 2, '0', STR_PAD_LEFT)]));
        }

        $this->post('/abonnement', $this->form(['phone' => '77 000 10 99']))->assertSessionHasErrors('throttle');

        $this->travel(61)->seconds();
        $this->post('/abonnement', $this->form(['phone' => '77 000 10 99']))->assertRedirect('/paiement');
    }

    public function test_a_landline_is_refused_with_the_mockup_message(): void
    {
        $this->post('/abonnement', $this->form(['phone' => '33 820 00 00']))
            ->assertSessionHasErrors(['phone' => 'Écrivez un numéro valide, par exemple 77 123 45 67.']);
    }

    public function test_home_shows_the_v1_hint_under_the_phone(): void
    {
        $this->get('/')->assertSee('FOTT vous contacte sur ce numéro.')->assertDontSee('Le lien de paiement arrive');
    }

    public function test_signup_with_a_partner_code_links_the_client_to_the_partner(): void
    {
        $partner = Partner::forceCreate(['name' => 'Amina Diop', 'code' => 'AMINA24', 'active' => true]);

        $this->post('/abonnement', $this->form(['partner_code' => ' amina 24 ']))->assertRedirect('/paiement');

        $this->assertTrue(Client::sole()->partner->is($partner));
    }

    public function test_partner_code_is_optional_but_must_exist_and_be_active_when_given(): void
    {
        Partner::forceCreate(['name' => 'Ancien', 'code' => 'VIEUX', 'active' => false]);

        $this->post('/abonnement', $this->form(['partner_code' => 'INCONNU']))->assertSessionHasErrors('partner_code');
        $this->post('/abonnement', $this->form(['partner_code' => 'VIEUX']))->assertSessionHasErrors('partner_code');
        $this->assertSame(0, Client::count());

        $this->post('/abonnement', $this->form(['partner_code' => '']))->assertRedirect('/paiement');
        $this->assertNull(Client::sole()->partner_id);
    }

    public function test_home_shows_the_optional_partner_code_field(): void
    {
        $this->get('/')->assertSee('name="partner_code"', false)->assertSee('Code partenaire');
    }
}

<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Quartier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\FottFixtures;
use Tests\TestCase;

class HomePageTest extends TestCase
{
    use FottFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedSettings();
    }

    public function test_home_shows_the_signup_form_from_the_database(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('<title>Votre linge. Notre priorité. · FOTT</title>', false)
            ->assertSee('action="/abonnement"', false)
            ->assertSee('name="_token"', false)
            ->assertSeeInOrder(['FOTT Essential', 'FOTT Comfort', 'FOTT Privilege'])
            ->assertSee("16\u{00A0}000")
            ->assertSee("883\u{00A0}200")
            ->assertSee('Dès 16'."\u{00A0}".'000 FCFA par mois.')
            ->assertSeeInOrder(['Almadies', 'Mamelles', 'Mermoz', 'Ngor', 'Ouakam', 'Yoff'])
            ->assertSee('Appelez le 78 156 01 56.')
            ->assertSee('href="tel:+221784319595"', false)
            ->assertSee('rel="manifest"', false);
    }

    public function test_home_follows_settings_and_hides_what_is_not_offered(): void
    {
        Plan::where('name', 'FOTT Privilege')->update(['on_sale' => false]);
        Quartier::where('name', 'Ngor')->update(['served' => false]);
        Plan::where('name', 'FOTT Essential')->update(['monthly_price' => 18000]);

        $this->get('/')
            ->assertOk()
            ->assertDontSee('FOTT Privilege')
            ->assertDontSee('value="Ngor"', false)
            ->assertSee('Dès 18'."\u{00A0}".'000 FCFA par mois.');
    }

    public function test_v1_gaps_with_the_mockup(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Ensuite, payez avec Wave')
            ->assertSee('href="/connexion"', false)
            ->assertDontSee('lien de paiement sur WhatsApp')
            ->assertDontSee('Devenir livreur')
            ->assertDontSee('/devenir-livreur')
            ->assertSee('<span class="payopt wave static"><span>Wave</span></span>', false)
            ->assertDontSee('Orange Money')
            ->assertDontSee('name="pay_method"', false);
    }

    public function test_office_login_address_is_not_linked_from_the_public_page(): void
    {
        $this->get('/')->assertDontSee('/bureau');
    }

    public function test_pwa_manifest_is_valid_json(): void
    {
        $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true);

        $this->assertSame('FOTT', $manifest['short_name']);
        foreach ($manifest['icons'] as $icon) {
            $this->assertFileExists(public_path(ltrim($icon['src'], '/')));
        }
    }
}

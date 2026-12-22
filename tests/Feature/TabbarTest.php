<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\FottFixtures;
use Tests\Concerns\OfficeFixtures;
use Tests\TestCase;

/** Barre d'onglets du bas (téléphone) : espace client et bureau, jamais sur les pages publiques. */
class TabbarTest extends TestCase
{
    use FottFixtures, OfficeFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedSettings();
    }

    public function test_client_pages_show_the_client_tabs_with_the_current_one_on(): void
    {
        $this->actingAs($this->activeClient(), 'client');

        $this->get('/client')->assertSee('class="narrow has-tabbar"', false)
            ->assertSeeInOrder(['class="tabbar"', 'href="/client" class="on"', 'href="/client/collecte" class=""', 'href="/client/profil" class=""'], false);
        $this->get('/client/profil')->assertSee('href="/client/profil" class="on"', false);
    }

    public function test_office_tabs_put_partners_settings_and_profile_under_more(): void
    {
        $this->asStaff($this->admin());

        $page = $this->get('/coord/clients')->assertSee('has-tabbar', false);
        $page->assertSeeInOrder(['class="tabbar"', 'href="/coord"', 'href="/coord/suivi"', 'href="/coord/clients" class="on"', 'href="/coord/livreurs"', 'Plus', 'href="/coord/partenaires"', 'href="/coord/reglages"', 'href="/coord/profil"', 'Sortir'], false);
        $this->get('/coord/profil')->assertSee('<summary class="on">', false);
        // Journal : plus dans le menu, ouvert depuis Réglages (qui reste allumé).
        $this->get('/coord/journal')->assertOk()->assertSee('<summary class="on">', false)->assertSee('href="/coord/reglages" class="on"', false);
        $this->get('/coord/reglages')->assertSee('href="/coord/journal"', false);
    }

    public function test_a_coordinator_does_not_see_settings_in_more(): void
    {
        $this->asStaff();

        $this->get('/coord')->assertDontSee('href="/coord/journal"', false)->assertDontSee('href="/coord/reglages"', false)->assertDontSee('href="/coord/partenaires"', false);
    }

    public function test_payment_page_has_payment_login_call_and_whatsapp_tabs(): void
    {
        $client = $this->unpaidClient();
        $this->withSession(['pay_client_id' => $client->id])->get('/paiement')->assertOk()
            ->assertSee('has-tabbar', false)
            ->assertSeeInOrder(['class="tabbar"', 'href="/paiement" class="on"', 'href="/connexion"', 'href="tel:+221781560156"', 'href="https://wa.me/221781560156"'], false)
            ->assertDontSee('href="/client/profil"', false);
    }

    public function test_public_pages_have_no_tabbar(): void
    {
        foreach (['/', '/connexion', '/bureau', '/conditions'] as $page) {
            $this->get($page)->assertDontSee('class="tabbar"', false)->assertDontSee('has-tabbar', false);
        }
    }
}

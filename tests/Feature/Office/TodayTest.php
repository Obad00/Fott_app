<?php

namespace Tests\Feature\Office;

use App\Actions\RequestLoginCode;
use App\Actions\RequestPickup;
use App\Enums\SettingType;
use App\Enums\Slot;
use App\Models\Laundry;
use App\Models\LoginCode;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\FottFixtures;
use Tests\Concerns\OfficeFixtures;
use Tests\TestCase;

class TodayTest extends TestCase
{
    use FottFixtures, OfficeFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedSettings();
        $this->freezeWednesday();
    }

    public function test_nothing_to_do(): void
    {
        $this->asStaff();

        $this->get('/coord')->assertOk()
            ->assertSee('<title>Aujourd’hui · FOTT</title>', false)
            ->assertSee('mercredi 25 novembre')
            ->assertSee('Rien à faire')
            ->assertSee('data-live="/coord/etat"', false);
    }

    public function test_cards_and_tab_title_count(): void
    {
        $this->unpaidClient(attrs: ['name' => 'Khady Inscrite']);
        $booked = $this->activeClient('2026-11-25', attrs: ['name' => 'Aminata Sarr']);
        app(RequestPickup::class)->handle($booked, CarbonImmutable::parse('2026-11-28'), Slot::Morning);
        $this->activeClient('2026-10-28', attrs: ['name' => 'Fin Proche']); // payé jusqu'au 27 nov.
        $this->asStaff();

        $this->get('/coord')->assertOk()
            ->assertSee('<title>(3) Aujourd’hui · FOTT</title>', false)
            ->assertSee('Nouveaux inscrits à encaisser')->assertSee('Khady Inscrite')
            ->assertSee('Abonnements à renouveler')->assertSee('Se termine le ven. 27 nov.')
            ->assertSee('Collectes à attribuer')->assertSee('Aminata Sarr')
            ->assertDontSee('Rien à faire')
            ->assertDontSee('J’ai payé')
            ->assertDontSee('Nouveaux livreurs');
    }

    public function test_login_codes_card_shows_the_code_only_while_it_is_valid(): void
    {
        $this->activeClient(attrs: ['name' => 'Fatou Diop', 'phone' => '221770001122']);
        app(RequestLoginCode::class)->handle('77 000 11 22', '10.0.0.1');
        $code = LoginCode::sole()->code_encrypted;
        $this->asStaff();

        $this->get('/coord')
            ->assertSee('Codes de connexion')
            ->assertSee('Appelez ce numéro et donnez le code. Ne le donnez jamais à quelqu’un qui vous appelle.')
            ->assertSee(substr($code, 0, 3).' '.substr($code, 3))
            ->assertSee('href="tel:+221770001122"', false)
            ->assertSee('<title>(1) Aujourd’hui · FOTT</title>', false);

        $this->travel(16)->minutes();
        $this->get('/coord')->assertDontSee('Codes de connexion')->assertDontSee(substr($code, 0, 3).' '.substr($code, 3));
    }

    public function test_live_route_returns_only_a_fingerprint_and_the_count(): void
    {
        $this->activeClient(attrs: ['name' => 'Fatou Diop', 'phone' => '221770001122']);
        app(RequestLoginCode::class)->handle('77 000 11 22', '10.0.0.1');
        $this->asStaff();

        $res = $this->getJson('/coord/etat')->assertOk();
        $this->assertSame(['v', 'n'], array_keys($res->json()));
        $this->assertSame(1, $res->json('n'));
        foreach (['Fatou', '221770001122', '77 000 11 22', LoginCode::sole()->code_encrypted] as $secret) {
            $this->assertStringNotContainsString($secret, $res->getContent());
        }

        $this->unpaidClient();
        $this->assertNotSame($res->json('v'), $this->getJson('/coord/etat')->json('v'));
        $this->assertSame(2, $this->getJson('/coord/etat')->json('n'));
    }

    public function test_kpis(): void
    {
        $a = $this->activeClient('2026-11-25');
        $this->activeClient('2026-11-01');
        $this->unpaidClient();
        app(RequestPickup::class)->handle($a, CarbonImmutable::parse('2026-11-29'), Slot::Afternoon);
        $this->asStaff();

        $this->get('/coord')->assertSeeInOrder(['<b>2</b><span>Abonnés', '<b>0</b><span>Linge en cours', '<b>1</b><span>Collectes ce week-end'], false);
    }

    public function test_unpaid_signups_show_how_long_ago_oldest_first(): void
    {
        $this->travel(-5)->days();
        $this->unpaidClient(attrs: ['name' => 'Inscrit Ancien']);
        $this->travelBack();
        $this->freezeWednesday();
        $this->unpaidClient(attrs: ['name' => 'Inscrit Aujourdhui']);
        $this->travel(-1)->days();
        $this->unpaidClient(attrs: ['name' => 'Inscrit Hier']);
        $this->freezeWednesday();
        $this->asStaff();

        $this->get('/coord')->assertSeeInOrder([
            'Inscrit Ancien', 'inscrit il y a 5 jours',
            'Inscrit Hier', 'inscrit il y a 1 jour',
            'Inscrit Aujourdhui', 'inscrit aujourd’hui',
        ]);
    }

    public function test_admin_is_warned_while_fott_numbers_or_laundry_are_missing(): void
    {
        $settings = app(Settings::class);
        $settings->set('contact_phones', [], SettingType::List);
        $settings->set('payment_number', '', SettingType::String);
        Laundry::query()->update(['active' => false]);

        $this->asStaff($this->coordinator());
        $this->get('/coord')->assertDontSee('Réglages à compléter');

        $this->asStaff($this->admin());
        $this->get('/coord')->assertSee('Réglages à compléter : téléphones FOTT, numéro Wave / Orange Money, une blanchisserie active.')
            ->assertSee('<a href="/coord/reglages">Ouvrir les Réglages</a>', false);

        $settings->set('contact_phones', ['221781560156'], SettingType::List);
        $settings->set('payment_number', '221781560156', SettingType::String);
        Laundry::query()->update(['active' => true]);
        $this->get('/coord')->assertDontSee('Réglages à compléter');
    }
}

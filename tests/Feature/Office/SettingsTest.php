<?php

namespace Tests\Feature\Office;

use App\Actions\ManageTeam;
use App\Actions\RequestPickup;
use App\Enums\Periodicity;
use App\Enums\Slot;
use App\Enums\StaffRole;
use App\Models\AuditLog;
use App\Models\ClosedDay;
use App\Models\Laundry;
use App\Models\Partner;
use App\Models\Quartier;
use App\Models\Staff;
use App\Models\Subscription;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\Concerns\FottFixtures;
use Tests\Concerns\OfficeFixtures;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use FottFixtures, OfficeFixtures, RefreshDatabase;

    private Staff $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedSettings();
        $this->freezeWednesday();
        $this->admin = $this->asStaff($this->admin());
    }

    public function test_a_plan_price_change_never_touches_existing_subscriptions(): void
    {
        $client = $this->activeClient('2026-11-25');
        $plan = $this->essential();
        $form = ['name' => 'FOTT Essential', 'quota_kg' => 25, 'cycles_included' => 2, 'monthly_price' => 18000, 'annual_price' => 172800, 'active' => 1];

        $this->post("/coord/reglages/formule/{$plan->id}", $form)->assertSessionHasErrors('reason');
        $this->post("/coord/reglages/formule/{$plan->id}", $form + ['reason' => 'Nouveaux tarifs'])->assertSessionHasNoErrors();

        $sub = $client->subscriptions()->sole();
        $this->assertSame([16000, 20], [$sub->price, $sub->quota_kg]);
        $this->assertSame([18000, 25], [$plan->fresh()->monthly_price, $plan->fresh()->quota_kg]);
        $this->assertSame(18000, Subscription::freezeFrom($plan->fresh(), Periodicity::Monthly)->price);
    }

    public function test_rules_quartiers_and_laundries(): void
    {
        $rules = ['overage_price_per_kg' => 1200, 'slot_capacity' => 15, 'annual_discount_pct' => 20, 'return_hours' => 48, 'booking_weeks_ahead' => 3, 'booking_cutoff_hours' => 12,
            'payment_number' => '78 156 01 56', 'contact_phones' => '78 156 01 56, 78 431 95 95', 'contact_whatsapp' => '221781560156', 'reason' => 'Ajustement'];
        $this->post('/coord/reglages/regles', $rules)->assertSessionHasNoErrors();
        $this->assertSame([1200, 15, 3], [app(Settings::class)->get('overage_price_per_kg'), app(Settings::class)->get('slot_capacity'), app(Settings::class)->get('booking_weeks_ahead')]);
        $this->post('/coord/reglages/regles', ['contact_phones' => '33 820 00 00'] + $rules)->assertSessionHasErrors('contact_phones');

        $this->post('/coord/reglages/quartier', ['quartier' => 'Fann', 'status' => 'desservi', 'reason' => 'Ouverture'])->assertSessionHasNoErrors();
        $this->post('/coord/reglages/quartier', ['quartier' => 'Ngor', 'status' => 'retire', 'reason' => 'Trop loin'])->assertSessionHasNoErrors();
        $this->assertTrue(Quartier::where('name', 'Fann')->value('served'));
        $this->assertFalse(Quartier::where('name', 'Ngor')->value('served'));

        $this->post('/coord/reglages/blanchisserie', ['name' => 'Blanchisserie Yoff', 'phone' => '77 000 00 10'])->assertSessionHasNoErrors();
        $l = Laundry::where('name', 'Blanchisserie Yoff')->sole();
        $this->post("/coord/reglages/blanchisserie/{$l->id}", ['name' => 'Blanchisserie Yoff', 'phone' => '', 'address' => 'Yoff'])->assertSessionHasNoErrors();
        $this->assertFalse($l->fresh()->active);
    }

    public function test_closing_a_day_with_pickups_is_refused_and_lists_them(): void
    {
        $cycle = app(RequestPickup::class)->handle($this->activeClient('2026-11-25'), CarbonImmutable::parse('2026-11-28'), Slot::Morning);

        $this->post('/coord/reglages/jour', ['date' => '2026-11-28', 'reason' => 'Fête'])
            ->assertSessionHasErrors(['date' => 'Des collectes sont déjà prévues ce jour-là : '.$cycle->reference.'. Déplacez-les ou annulez-les d’abord.']);
        $this->post('/coord/reglages/jour', ['date' => '2026-11-29', 'reason' => 'Fête'])->assertSessionHasNoErrors();
        $day = ClosedDay::sole();
        $this->post("/coord/reglages/jour/{$day->id}/supprimer")->assertSessionHasNoErrors();
        $this->assertSame(0, ClosedDay::count());
    }

    public function test_team_creation_and_password_rules(): void
    {
        $this->post('/coord/reglages/equipe', ['name' => 'Coumba Ndiaye', 'phone' => '77 000 00 30', 'role' => 'coordinateur', 'password' => 'court'])
            ->assertSessionHasErrors(['password' => 'Le mot de passe doit faire au moins 10 caractères.']);
        $this->post('/coord/reglages/equipe', ['name' => 'Coumba Ndiaye', 'phone' => '77 000 00 30', 'role' => 'coordinateur', 'password' => 'un-mot-de-passe'])->assertSessionHasNoErrors();
        $this->assertSame(StaffRole::Coordinator, Staff::where('phone', '221770000030')->value('role'));
        $this->post('/coord/reglages/equipe', ['name' => 'Autre', 'phone' => '77 000 00 30', 'role' => 'admin', 'password' => 'un-mot-de-passe'])->assertSessionHasErrors('phone');
    }

    public function test_the_last_admin_cannot_be_disabled_or_demoted(): void
    {
        $this->post("/coord/reglages/equipe/{$this->admin->id}", ['role' => 'coordinateur', 'active' => 1, 'reason' => 'Test'])
            ->assertSessionHasErrors(['role' => 'Impossible : c’est le dernier administrateur actif.']);
        $this->post("/coord/reglages/equipe/{$this->admin->id}", ['role' => 'admin', 'reason' => 'Test'])->assertSessionHasErrors('role');

        $second = Staff::factory()->admin()->create();
        $this->post("/coord/reglages/equipe/{$second->id}", ['role' => 'coordinateur', 'active' => 1, 'reason' => 'Changement'])->assertSessionHasNoErrors();
        $this->assertSame(StaffRole::Coordinator, $second->fresh()->role);
    }

    /** Vraie connexion par /bureau, puis requêtes « fraîches » (le guard recharge l'utilisateur en base). */
    private function realLogin(string $phone, string $password): void
    {
        $this->app['auth']->forgetGuards();
        $this->post('/bureau', ['phone' => $phone, 'password' => $password])->assertRedirect('/coord');
    }

    private function freshGet(string $url)
    {
        $this->app['auth']->forgetGuards();

        return $this->get($url);
    }

    public function test_a_password_change_logs_out_the_other_sessions_of_that_person(): void
    {
        $this->coordinator(['phone' => '221770000031', 'password' => 'ancien-mot-de-passe']);
        $this->realLogin('77 000 00 31', 'ancien-mot-de-passe');
        $this->freshGet('/coord')->assertOk(); // empreinte du mot de passe en session

        $coord = Staff::where('phone', '221770000031')->sole();
        app(ManageTeam::class)->update($this->admin, $coord, StaffRole::Coordinator, true, 'nouveau-mot-de-passe', null);

        $this->freshGet('/coord')->assertRedirect('/bureau');
        $this->assertFalse(Auth::guard('staff')->check());
    }

    public function test_changing_my_own_password_keeps_my_session(): void
    {
        $admin = $this->admin(['phone' => '221770000032', 'password' => 'ancien-mot-de-passe']);
        $this->realLogin('77 000 00 32', 'ancien-mot-de-passe');
        $this->freshGet('/coord')->assertOk();

        $this->app['auth']->forgetGuards();
        $this->post("/coord/reglages/equipe/{$admin->id}", ['role' => 'admin', 'active' => 1, 'password' => 'mon-nouveau-mot-de-passe'])->assertSessionHasNoErrors();

        $this->freshGet('/coord')->assertOk();
        $this->freshGet('/coord/reglages')->assertOk();
    }

    public function test_admin_adds_and_edits_partners_and_sees_their_clients(): void
    {
        // Un code envoyé par formulaire est ignoré : il est toujours généré.
        $this->post('/coord/partenaires', ['name' => 'Amina Diop', 'code' => 'CHOISI', 'phone' => '77 000 00 20'])->assertSessionHasNoErrors();
        $partner = Partner::sole();
        $this->assertMatchesRegularExpression('/^[ABCDEFGHJKMNPQRSTUVWXYZ2-9]{6}$/', $partner->code);
        $this->assertSame(['221770000020', true], [$partner->phone, $partner->active]);
        $this->assertSame(1, AuditLog::where('action', 'Partenaire ajouté')->count());
        $this->post('/coord/partenaires', ['name' => 'Autre'])->assertSessionHas('status', fn ($s) => str_contains($s, Partner::latest('id')->value('code')));
        $this->assertNotSame($partner->code, Partner::latest('id')->value('code'));

        $client = $this->activeClient('2026-11-25');
        $client->partner_id = $partner->id;
        $client->save();
        $this->get('/coord/partenaires')->assertOk()->assertSee($partner->code)->assertSee('1 client');
        $this->get("/coord/clients?vue=tous&partenaire={$partner->id}")->assertOk()->assertSee($client->name)->assertSee('Clients amenés par');
        $this->get("/coord/client/{$client->id}")->assertOk()->assertSee('Amené par le partenaire');

        $code = $partner->code;
        $this->post("/coord/partenaires/{$partner->id}", ['name' => 'Amina Diop', 'code' => 'AUTRE'])->assertSessionHasNoErrors();
        $this->assertFalse($partner->fresh()->active);
        $this->assertSame($code, $partner->fresh()->code, 'le code ne change jamais');
        $this->assertSame($partner->id, $client->fresh()->partner_id, 'désactiver garde les clients');
    }

    public function test_coordinator_cannot_manage_partners(): void
    {
        $this->asStaff($this->coordinator());
        $this->get('/coord/partenaires')->assertForbidden();
        $this->post('/coord/partenaires', ['name' => 'X'])->assertForbidden();
        $this->get('/coord')->assertDontSee('href="/coord/partenaires"', false);
        $this->assertSame(0, Partner::count());
    }
}

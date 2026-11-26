<?php

namespace Tests\Feature\Office;

use App\Enums\StaffRole;
use App\Models\Plan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\FottFixtures;
use Tests\Concerns\OfficeFixtures;
use Tests\TestCase;

/** Administrateur : tout. Coordinateur : tout sauf Réglages et équipe (erreur 403). */
class RolesTest extends TestCase
{
    use FottFixtures, OfficeFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedSettings();
    }

    public function test_coordinator_gets_403_on_settings_and_team(): void
    {
        $coord = $this->asStaff($this->coordinator());
        $plan = Plan::first();

        $this->get('/coord/reglages')->assertForbidden();
        $this->post('/coord/reglages/equipe', ['name' => 'X', 'phone' => '77 111 11 11', 'role' => 'admin', 'password' => 'mot-de-passe-long'])->assertForbidden();
        // Compte qui existe vraiment (sur MySQL, les ids ne repartent pas de 1 entre les tests).
        $this->post("/coord/reglages/equipe/{$coord->id}", ['role' => 'admin', 'active' => 1])->assertForbidden();
        $this->assertSame(StaffRole::Coordinator, $coord->fresh()->role);
        $this->post("/coord/reglages/formule/{$plan->id}", ['name' => 'X'])->assertForbidden();
        $this->post('/coord/reglages/regles', [])->assertForbidden();
        $this->post('/coord/reglages/jour', ['date' => '2026-12-31'])->assertForbidden();

        $this->get('/coord')->assertDontSee('href="/coord/reglages"', false);
        foreach (['/coord', '/coord/suivi', '/coord/clients', '/coord/livreurs', '/coord/journal'] as $page) {
            $this->get($page)->assertOk();
        }
    }

    public function test_admin_sees_and_opens_settings(): void
    {
        $this->asStaff($this->admin());

        $this->get('/coord')->assertSee('href="/coord/reglages"', false);
        $this->get('/coord/reglages')->assertOk()->assertSee('Formules')->assertSee('Équipe du bureau')->assertDontSee('Branchements');
    }
}

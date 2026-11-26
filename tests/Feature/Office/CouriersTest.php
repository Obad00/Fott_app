<?php

namespace Tests\Feature\Office;

use App\Actions\RequestPickup;
use App\Enums\CourierStatus;
use App\Enums\Slot;
use App\Models\Courier;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\FottFixtures;
use Tests\Concerns\OfficeFixtures;
use Tests\TestCase;

class CouriersTest extends TestCase
{
    use FottFixtures, OfficeFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedSettings();
        $this->freezeWednesday();
    }

    public function test_office_adds_a_courier(): void
    {
        $this->asStaff();

        $this->post('/coord/livreurs', ['name' => 'Ousmane Sow', 'phone' => '77 000 00 03', 'transport' => 'moto'])->assertSessionHasNoErrors();
        $courier = Courier::sole();
        $this->assertSame(['221770000003', CourierStatus::Active], [$courier->phone, $courier->status]);
        $this->post('/coord/livreurs', ['name' => 'Doublon', 'phone' => '+221 77 000 00 03', 'transport' => 'moto'])
            ->assertSessionHasErrors(['phone' => 'Ce numéro est déjà celui d’un livreur.']);
        $this->get('/coord/livreurs')->assertSee('Ousmane Sow')->assertSee('Désactiver');
    }

    public function test_a_disabled_courier_cannot_be_assigned_and_keeps_his_pickups_visible(): void
    {
        $courier = Courier::factory()->create(['name' => 'Ousmane Sow']);
        $cycle = app(RequestPickup::class)->handle($this->activeClient('2026-11-25'), CarbonImmutable::parse('2026-11-28'), Slot::Morning);
        $cycle->update(['courier_id' => $courier->id]);
        $other = app(RequestPickup::class)->handle($this->activeClient('2026-11-25'), CarbonImmutable::parse('2026-11-29'), Slot::Morning);
        $this->asStaff();

        $this->post("/coord/livreur/{$courier->id}/statut", ['status' => 'desactive'])->assertSessionHasErrors('reason');
        $this->post("/coord/livreur/{$courier->id}/statut", ['status' => 'desactive', 'reason' => 'Arrêt'])->assertSessionHasNoErrors();

        $this->assertSame($courier->id, $cycle->fresh()->courier_id, 'le passage en cours garde son livreur');
        $this->get('/coord/suivi')->assertSee('Ousmane Sow (désactivé)');
        $this->post("/coord/cycle/{$other->id}/livreur", ['livreur_id' => $courier->id])->assertSessionHasErrors(['livreur_id' => 'Ce livreur n’est pas actif.']);

        $this->post("/coord/livreur/{$courier->id}/statut", ['status' => 'actif'])->assertSessionHasNoErrors();
        $this->assertSame(CourierStatus::Active, $courier->fresh()->status);
    }
}

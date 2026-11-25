<?php

namespace Tests\Feature\Office;

use App\Actions\RequestPickup;
use App\Enums\CourierStatus;
use App\Enums\CycleStep;
use App\Enums\Slot;
use App\Models\AuditLog;
use App\Models\Courier;
use App\Models\Cycle;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\FottFixtures;
use Tests\Concerns\OfficeFixtures;
use Tests\TestCase;

class AssignCourierTest extends TestCase
{
    use FottFixtures, OfficeFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedSettings();
        $this->freezeWednesday();
    }

    private function booking(string $day = '2026-11-28'): Cycle
    {
        return app(RequestPickup::class)->handle($this->activeClient('2026-11-25'), CarbonImmutable::parse($day), Slot::Morning);
    }

    public function test_assign_then_change_courier_is_journalised(): void
    {
        $cycle = $this->booking();
        [$ousmane, $pape] = [Courier::factory()->create(['name' => 'Ousmane Sow']), Courier::factory()->create(['name' => 'Pape Gueye'])];
        $this->asStaff();

        $this->from('/coord')->post("/coord/cycle/{$cycle->id}/livreur", ['livreur_id' => $ousmane->id])->assertRedirect('/coord');
        $this->assertSame($ousmane->id, $cycle->fresh()->courier_id);
        $this->get('/coord')->assertSee('Livreur attribué : Ousmane Sow.')->assertDontSee('Collectes à attribuer');

        $this->post("/coord/cycle/{$cycle->id}/livreur", ['livreur_id' => $pape->id]);
        $log = AuditLog::where('action', 'Livreur changé')->sole();
        $this->assertSame(['avant' => 'Ousmane Sow', 'après' => 'Pape Gueye'], $log->data);
    }

    public function test_an_inactive_courier_cannot_be_assigned(): void
    {
        $cycle = $this->booking();
        $off = Courier::factory()->create(['status' => CourierStatus::Disabled]);
        $this->asStaff();

        $this->post("/coord/cycle/{$cycle->id}/livreur", ['livreur_id' => $off->id])
            ->assertSessionHasErrors(['livreur_id' => 'Ce livreur n’est pas actif.']);
        $this->assertNull($cycle->fresh()->courier_id);
    }

    public function test_group_assignment_skips_finished_pickups_and_lists_them(): void
    {
        $a = $this->booking('2026-11-28');
        $b = $this->booking('2026-11-29');
        $done = $this->booking('2026-12-05');
        $done->update(['step' => CycleStep::Cancelled]);
        $ousmane = Courier::factory()->create(['name' => 'Ousmane Sow']);
        $this->asStaff();

        $this->from('/coord')->post('/coord/collectes/attribuer', ['ids' => [$a->id, $b->id, $done->id], 'livreur_id' => $ousmane->id])
            ->assertRedirect('/coord')
            ->assertSessionHas('status', '2 collectes attribuées à Ousmane Sow. Ignorées (déjà terminées) : '.$done->reference.'.');

        $this->assertSame([$ousmane->id, $ousmane->id, null], [$a->fresh()->courier_id, $b->fresh()->courier_id, $done->fresh()->courier_id]);
    }

    public function test_group_form_lists_every_pickup_to_assign(): void
    {
        $this->booking('2026-11-28');
        $this->booking('2026-11-29');
        Courier::factory()->create(['name' => 'Ousmane Sow']);
        $this->asStaff();

        $this->get('/coord')->assertSee('Tout donner à')->assertSee('Attribuer les 2')->assertSee('name="ids[]"', false);
    }
}

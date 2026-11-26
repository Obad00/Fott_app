<?php

namespace Tests\Feature\Office;

use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\FottFixtures;
use Tests\Concerns\OfficeFixtures;
use Tests\TestCase;

class JournalTest extends TestCase
{
    use FottFixtures, OfficeFixtures, RefreshDatabase;

    public function test_journal_filters_by_object_actor_and_date(): void
    {
        $this->seedSettings();
        $this->freezeWednesday();
        $awa = $this->admin();
        $moussa = $this->coordinator();
        $client = $this->unpaidClient();
        AuditLog::record('Action Awa', $awa, $client, 'motif A');
        AuditLog::record('Action Moussa', $moussa, null, 'motif M');
        $this->travel(-3)->days();
        AuditLog::record('Action Ancienne', $awa, $client);
        $this->freezeWednesday();
        $this->asStaff($moussa);

        $this->get('/coord/journal')->assertOk()->assertSee('Action Awa')->assertSee('Action Moussa')->assertSee('Action Ancienne');
        $this->get('/coord/journal?objet=client')->assertSee('Action Awa')->assertDontSee('Action Moussa');
        $this->get('/coord/journal?objet=aucun')->assertSee('Action Moussa')->assertDontSee('Action Awa');
        $this->get('/coord/journal?acteur=staff:'.$moussa->id)->assertSee('Action Moussa')->assertDontSee('Action Awa');
        $this->get('/coord/journal?du=2026-11-25&au=2026-11-25')->assertSee('Action Awa')->assertDontSee('Action Ancienne');
        $this->get('/coord/journal?acteur=pirate')->assertSessionHasErrors('acteur');
    }
}

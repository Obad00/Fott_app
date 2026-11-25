<?php

namespace Tests\Feature\Models;

use App\Enums\ActorType;
use App\Enums\SettingType;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Staff;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModelsTest extends TestCase
{
    use RefreshDatabase;

    public function test_phones_are_normalized_when_saved(): void
    {
        $client = Client::factory()->create(['phone' => '77 123 45 67']);

        $this->assertSame('221771234567', $client->fresh()->phone);
        $this->assertSame('77 123 45 67', $client->phone_display);
        $this->assertTrue(Client::wherePhone('+221 77 123 45 67')->exists());
    }

    public function test_audit_log_records_actor_subject_and_reason(): void
    {
        $staff = Staff::factory()->create();
        $client = Client::factory()->create();

        $log = AuditLog::record('Poids corrigé', $staff, $client, 'Erreur de saisie', ['avant' => 23, 'après' => 21]);
        $log->refresh();

        $this->assertSame(ActorType::Staff, $log->actor_type);
        $this->assertTrue($log->actor->is($staff));
        $this->assertTrue($log->subject->is($client));
        $this->assertSame('client', $log->subject_type);
        $this->assertSame(['avant' => 23, 'après' => 21], $log->data);

        $system = AuditLog::record('Abonnements expirés');
        $this->assertSame(ActorType::System, $system->actor_type);
        $this->assertNull($system->actor_id);
    }

    public function test_settings_are_typed(): void
    {
        $settings = app(Settings::class);
        $settings->set('slot_capacity', '20', SettingType::Integer);
        $settings->set('contact_phones', ['221781560156'], SettingType::List);

        $this->assertSame(20, $settings->get('slot_capacity'));
        $this->assertSame(['221781560156'], $settings->get('contact_phones'));
        $this->assertSame('default', $settings->get('missing', 'default'));
    }
}

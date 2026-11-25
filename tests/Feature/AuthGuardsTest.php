<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Staff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class AuthGuardsTest extends TestCase
{
    use RefreshDatabase;

    public function test_client_and_staff_guards_are_separate(): void
    {
        $staff = Staff::factory()->create();
        $client = Client::factory()->create();

        $this->actingAs($staff, 'staff');
        $this->assertTrue(Auth::guard('staff')->check());
        $this->assertFalse(Auth::guard('client')->check());

        $this->actingAs($client, 'client');
        $this->assertTrue(Auth::guard('client')->user()->is($client));
        $this->assertTrue(Auth::guard('staff')->user()->is($staff));
    }

    public function test_staff_logs_in_with_phone_and_password(): void
    {
        Staff::factory()->create(['phone' => '77 000 00 01', 'password' => 'un-mot-de-passe-long']);

        $this->assertTrue(Auth::guard('staff')->attempt(['phone' => '221770000001', 'password' => 'un-mot-de-passe-long']));
        $this->assertFalse(Auth::guard('staff')->attempt(['phone' => '221770000001', 'password' => 'mauvais-mot-de-passe']));
    }

    public function test_only_active_admins_manage_settings(): void
    {
        $admin = Staff::factory()->admin()->create();
        $coord = Staff::factory()->create();
        $inactiveAdmin = Staff::factory()->admin()->inactive()->create();
        $client = Client::factory()->create();

        $this->assertTrue(Gate::forUser($admin)->allows('manage-settings'));
        $this->assertFalse(Gate::forUser($coord)->allows('manage-settings'));
        $this->assertFalse(Gate::forUser($inactiveAdmin)->allows('manage-settings'));
        $this->assertFalse(Gate::forUser($client)->allows('manage-settings'));

        $this->assertTrue(Gate::forUser($coord)->allows('use-office'));
        $this->assertFalse(Gate::forUser($client)->allows('use-office'));
    }
}

<?php

namespace Tests\Feature;

use App\Enums\StaffRole;
use App\Models\Client;
use App\Models\Courier;
use App\Models\Laundry;
use App\Models\Plan;
use App\Models\Quartier;
use App\Models\Staff;
use App\Support\Settings;
use Database\Seeders\DemoSeeder;
use Database\Seeders\SettingsSeeder;
use Database\Seeders\StaffSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SeedersTest extends TestCase
{
    use RefreshDatabase;

    public function test_settings_seeder_creates_the_mockup_values(): void
    {
        $this->seed(SettingsSeeder::class);
        $settings = app(Settings::class);

        $this->assertSame(['FOTT Essential', 'FOTT Comfort', 'FOTT Privilege'], Plan::onSale()->pluck('name')->all());
        $this->assertSame([20, 60, 120], Plan::onSale()->pluck('quota_kg')->all());
        $this->assertSame([16000, 48000, 92000], Plan::onSale()->pluck('monthly_price')->all());
        $this->assertSame(6, Quartier::served()->count());
        // Aucune donnée fictive : pas de blanchisserie ; numéros FOTT confirmés par le client.
        $this->assertSame(0, Laundry::count());
        $this->assertSame(['221784319595', '221761560156'], $settings->get('contact_phones'));
        $this->assertSame('221781560156', $settings->get('contact_whatsapp'));
        $this->assertSame('221784319595', $settings->get('payment_number'));
        $this->assertSame(1000, $settings->get('overage_price_per_kg'));
        $this->assertSame(20, $settings->get('slot_capacity'));
        $this->assertSame(48, $settings->get('return_hours'));
    }

    public function test_settings_seeder_does_not_overwrite_admin_changes(): void
    {
        $this->seed(SettingsSeeder::class);
        app(Settings::class)->set('slot_capacity', 12);
        Plan::where('name', 'FOTT Essential')->update(['monthly_price' => 17000]);

        $this->seed(SettingsSeeder::class);

        $this->assertSame(12, app(Settings::class)->get('slot_capacity'));
        $this->assertSame(17000, Plan::where('name', 'FOTT Essential')->value('monthly_price'));
        $this->assertSame(3, Plan::count());
    }

    public function test_staff_seeder_creates_the_office_members_with_the_shared_password(): void
    {
        config(['fott.staff_initial_password' => 'mot-de-passe-bureau']);
        $this->seed(StaffSeeder::class);
        $this->seed(StaffSeeder::class); // relançable sans doublon

        $this->assertSame(2, Staff::count());
        $admin = Staff::where('phone', '221784319595')->firstOrFail();
        $this->assertSame('Stéphane Mancabo', $admin->name);
        $this->assertSame(StaffRole::Admin, $admin->role);
        $this->assertTrue(Hash::check('mot-de-passe-bureau', $admin->password));
        $this->assertSame(StaffRole::Coordinator, Staff::where('phone', '221781560156')->value('role'));
    }

    public function test_staff_seeder_never_changes_an_existing_account(): void
    {
        config(['fott.staff_initial_password' => 'mot-de-passe-bureau']);
        $this->seed(StaffSeeder::class);
        Staff::where('phone', '221784319595')->firstOrFail()->update(['password' => 'choisi-par-stephane']);

        config(['fott.staff_initial_password' => 'autre-mot-de-passe']);
        $this->seed(StaffSeeder::class);

        $this->assertTrue(Hash::check('choisi-par-stephane', Staff::where('phone', '221784319595')->value('password')));
    }

    public function test_staff_seeder_draws_a_random_password_when_none_is_set(): void
    {
        config(['fott.staff_initial_password' => '']);
        $this->seed(StaffSeeder::class);

        $passwords = Staff::pluck('password');
        $this->assertSame(2, $passwords->count());
        $this->assertFalse(Hash::check('', $passwords[0]));
        $this->assertNotSame($passwords[0], $passwords[1]);
    }

    public function test_staff_seeder_refuses_a_short_password(): void
    {
        config(['fott.staff_initial_password' => 'court']);

        $this->expectExceptionMessage('moins de 10 caractères');
        $this->seed(StaffSeeder::class);
    }

    public function test_demo_seeder_creates_fictional_team_clients_and_couriers(): void
    {
        config(['fott.demo_staff_password' => 'mot-de-passe-de-test']);
        $this->seed(SettingsSeeder::class);
        $this->seed(DemoSeeder::class);
        $this->seed(DemoSeeder::class); // relançable sans doublon

        $this->assertSame(1, Staff::where('role', StaffRole::Admin)->count());
        $this->assertSame(1, Staff::where('role', StaffRole::Coordinator)->count());
        $this->assertTrue(Hash::check('mot-de-passe-de-test', Staff::first()->password));
        $this->assertSame(2, Courier::count());
        $this->assertGreaterThanOrEqual(3, Client::count());
        $this->assertSame(Client::count(), Client::has('subscriptions', '=', 1)->count());
        // Numéros fictifs uniquement
        $this->assertSame(0, Client::where('phone', 'not like', '22177000%')->count());
    }

    public function test_demo_seeder_refuses_a_short_password(): void
    {
        config(['fott.demo_staff_password' => 'court']);
        $this->seed(SettingsSeeder::class);

        $this->expectExceptionMessage('moins de 10 caractères');
        $this->seed(DemoSeeder::class);
    }

    public function test_demo_seeder_stops_when_the_password_is_empty(): void
    {
        config(['fott.demo_staff_password' => '']);
        $this->seed(SettingsSeeder::class);

        $this->expectExceptionMessage('DEMO_STAFF_PASSWORD est vide');
        $this->seed(DemoSeeder::class);
    }

    public function test_running_the_demo_seeder_twice_creates_no_duplicate_anywhere(): void
    {
        config(['fott.demo_staff_password' => 'mot-de-passe-de-test']);
        $this->seed(SettingsSeeder::class);
        $this->seed(DemoSeeder::class);
        $tables = ['staff', 'couriers', 'clients', 'subscriptions', 'payments', 'cycles', 'audit_logs', 'plans', 'quartiers', 'laundries', 'settings'];
        $count = fn () => array_combine($tables, array_map(fn ($t) => DB::table($t)->count(), $tables));
        $before = $count();

        $this->seed(SettingsSeeder::class);
        $this->seed(DemoSeeder::class);

        $this->assertSame($before, $count());
    }
}

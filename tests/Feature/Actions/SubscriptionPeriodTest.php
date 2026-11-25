<?php

namespace Tests\Feature\Actions;

use App\Enums\CycleStep;
use App\Enums\Periodicity;
use App\Enums\Slot;
use App\Models\Cycle;
use App\Models\Subscription;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\FottFixtures;
use Tests\TestCase;

/** Période « du mois » : depuis la date de début de l'abonnement, pas le mois calendaire. */
class SubscriptionPeriodTest extends TestCase
{
    use FottFixtures, RefreshDatabase;

    private function subscription(string $start, Periodicity $p = Periodicity::Monthly): Subscription
    {
        $s = new Subscription(['periodicity' => $p]);
        $s->starts_on = CarbonImmutable::parse($start);
        $s->ends_on = Subscription::endsOnFor(CarbonImmutable::parse($start), $p);

        return $s;
    }

    private function assertPeriod(Subscription $s, string $day, ?string $start, ?string $end): void
    {
        $p = $s->periodAt(CarbonImmutable::parse($day));
        if ($start === null) {
            $this->assertNull($p, "$day doit être hors abonnement");

            return;
        }
        $this->assertSame([$start, $end], [$p->start->toDateString(), $p->end->toDateString()], "jour $day");
    }

    public static function monthly(): array
    {
        return [
            // [début, jour testé, début de période attendu, fin attendue]
            'le 18 : du 18 au 17' => ['2026-11-18', '2026-11-30', '2026-11-18', '2026-12-17'],
            'premier jour' => ['2026-11-18', '2026-11-18', '2026-11-18', '2026-12-17'],
            'dernier jour' => ['2026-11-18', '2026-12-17', '2026-11-18', '2026-12-17'],
            'début de mois' => ['2026-12-01', '2026-12-31', '2026-12-01', '2026-12-31'],
            'fin de mois (31)' => ['2026-12-31', '2027-01-20', '2026-12-31', '2027-01-30'],
            'février (31 janv.)' => ['2027-01-31', '2027-02-27', '2027-01-31', '2027-02-27'],
            'février bissextile' => ['2028-01-31', '2028-02-28', '2028-01-31', '2028-02-28'],
            'le 29 févr.' => ['2028-02-29', '2028-03-28', '2028-02-29', '2028-03-28'],
        ];
    }

    #[DataProvider('monthly')]
    public function test_monthly_period(string $start, string $day, string $from, string $to): void
    {
        $this->assertPeriod($this->subscription($start), $day, $from, $to);
    }

    public function test_paid_until_is_the_day_before_the_same_date_next_month(): void
    {
        $this->assertSame('2026-12-17', Subscription::endsOnFor(CarbonImmutable::parse('2026-11-18'), Periodicity::Monthly)->toDateString());
        $this->assertSame('2027-02-27', Subscription::endsOnFor(CarbonImmutable::parse('2027-01-31'), Periodicity::Monthly)->toDateString());
        $this->assertSame('2027-11-17', Subscription::endsOnFor(CarbonImmutable::parse('2026-11-18'), Periodicity::Annual)->toDateString());
    }

    public function test_outside_the_subscription_there_is_no_period(): void
    {
        $s = $this->subscription('2026-11-18');
        $this->assertPeriod($s, '2026-11-17', null, null);
        $this->assertPeriod($s, '2026-12-18', null, null);
        $this->assertNull((new Subscription)->periodAt());
    }

    public function test_annual_subscription_is_cut_into_twelve_periods_without_drift(): void
    {
        $s = $this->subscription('2027-01-31', Periodicity::Annual);

        $this->assertPeriod($s, '2027-02-10', '2027-01-31', '2027-02-27');
        $this->assertPeriod($s, '2027-02-28', '2027-02-28', '2027-03-30');
        $this->assertPeriod($s, '2027-03-31', '2027-03-31', '2027-04-29'); // retour au 31 après février
        $this->assertPeriod($s, '2027-04-30', '2027-04-30', '2027-05-30');
        $this->assertPeriod($s, '2028-01-30', '2027-12-31', '2028-01-30'); // 12e et dernière période
        $this->assertPeriod($s, '2028-01-31', null, null);

        $starts = [];
        for ($d = CarbonImmutable::parse('2027-01-31'); $d->lte($s->ends_on); $d = $d->addDay()) {
            $starts[$s->periodAt($d)->start->toDateString()] = true;
        }
        $this->assertCount(12, $starts);
    }

    public function test_usage_counts_cycles_and_kilos_of_the_period_only(): void
    {
        $this->seedSettings();
        $client = $this->activeClient('2026-11-18');
        $sub = $client->subscriptions()->first();
        $make = fn (string $date, CycleStep $step, ?int $kg = null) => Cycle::create([
            'client_id' => $client->id, 'subscription_id' => $sub->id, 'pickup_date' => $date,
            'slot' => Slot::Morning, 'step' => $step, 'weight_kg' => $kg,
        ]);
        $make('2026-11-21', CycleStep::Delivered, 12);
        $make('2026-11-28', CycleStep::Cancelled);           // annulée : ne compte pas
        $make('2026-12-12', CycleStep::PickedUp, 9);
        $make('2026-12-19', CycleStep::Planned);             // après la fin : autre période

        $period = $sub->periodAt(CarbonImmutable::parse('2026-12-01'));
        $this->assertSame(['cycles' => 2, 'kg' => 21], $sub->usageIn($period));
    }
}

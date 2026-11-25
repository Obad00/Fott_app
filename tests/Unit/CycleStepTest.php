<?php

namespace Tests\Unit;

use App\Enums\CycleStep;
use PHPUnit\Framework\TestCase;

class CycleStepTest extends TestCase
{
    public function test_normal_path_goes_through_every_step_in_order(): void
    {
        $path = [];
        for ($s = CycleStep::Planned; $s; $s = $s->next()) {
            $path[] = $s->value;
        }

        $this->assertSame(['planifie', 'recupere', 'blanchisserie', 'en_route', 'remis', 'livre'], $path);
    }

    public function test_open_steps_exclude_delivered_and_cancelled(): void
    {
        $this->assertNotContains(CycleStep::Delivered, CycleStep::open());
        $this->assertNotContains(CycleStep::Cancelled, CycleStep::open());
        $this->assertCount(5, CycleStep::open());
        $this->assertNull(CycleStep::Cancelled->next());
    }

    public function test_every_step_after_planned_has_a_timestamp_column(): void
    {
        foreach (CycleStep::cases() as $step) {
            if ($step !== CycleStep::Planned) {
                $this->assertNotNull($step->timestampColumn(), $step->value);
            }
        }
    }
}

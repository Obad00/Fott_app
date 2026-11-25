<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** Période de forfait : du premier au dernier jour inclus (dates sans heure). */
final class Period
{
    public function __construct(
        public readonly CarbonImmutable $start,
        public readonly CarbonImmutable $end,
    ) {}

    public function contains(CarbonInterface $date): bool
    {
        $d = $date->toDateString();

        return $d >= $this->start->toDateString() && $d <= $this->end->toDateString();
    }

    public function equals(self $other): bool
    {
        return $this->start->equalTo($other->start) && $this->end->equalTo($other->end);
    }
}

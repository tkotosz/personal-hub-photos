<?php

declare(strict_types=1);

namespace App\Tests\Support;

use DateTimeImmutable;
use Psr\Clock\ClockInterface;
use Safe\DateTimeImmutable as SafeDateTimeImmutable;

/** The time now, and as many minutes later as a scenario says. */
final class MovedClock implements ClockInterface
{
    private int $minutes = 0;

    public function pass(int $minutes): void
    {
        $this->minutes += $minutes;
    }

    public function now(): DateTimeImmutable
    {
        return new SafeDateTimeImmutable("now +$this->minutes minutes");
    }
}

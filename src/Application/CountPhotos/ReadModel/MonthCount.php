<?php

declare(strict_types=1);

namespace App\Application\CountPhotos\ReadModel;

/** How many photos were taken in a month (`2026-07`, in UTC). */
final readonly class MonthCount
{
    public function __construct(public string $month, public int $count)
    {
    }
}

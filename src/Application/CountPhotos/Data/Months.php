<?php

declare(strict_types=1);

namespace App\Application\CountPhotos\Data;

use App\Application\CountPhotos\ReadModel\MonthCount;

/** The months that have photos, the latest first. */
final readonly class Months
{
    /** @param list<MonthCount> $months */
    public function __construct(public array $months)
    {
    }
}

<?php

declare(strict_types=1);

namespace App\Application\CountPhotos\ReadModel;

use App\Application\ListPhotos\ReadModel\PhotoFilter;
use RuntimeException;

/** The photos counted. It can be down: that throws. */
interface CountedPhotos
{
    /**
     * @return list<MonthCount> the months that have photos, the latest first
     * @throws RuntimeException the store is down
     */
    public function byMonth(PhotoFilter $filter): array;
}

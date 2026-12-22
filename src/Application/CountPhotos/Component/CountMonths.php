<?php

declare(strict_types=1);

namespace App\Application\CountPhotos\Component;

use App\Application\CountPhotos\Data\Months;
use App\Application\CountPhotos\ReadModel\CountedPhotos;
use App\Application\ListPhotos\ReadModel\PhotoFilter;

/** The photos counted by month. The store can be down: that throws. */
final readonly class CountMonths
{
    public function __construct(private CountedPhotos $photos)
    {
    }

    public function __invoke(PhotoFilter $filter): Months
    {
        return new Months($this->photos->byMonth($filter));
    }
}

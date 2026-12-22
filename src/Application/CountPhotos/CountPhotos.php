<?php

declare(strict_types=1);

namespace App\Application\CountPhotos;

use App\Application\CountPhotos\Component\CountMonths;
use App\Application\CountPhotos\Data\Months;
use App\Application\ListPhotos\ReadModel\PhotoFilter;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: how many photos each month has. */
final readonly class CountPhotos
{
    /** @return Pipeline<PhotoFilter, Months, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PhotoFilter::class, 'Count photos')
            ->pipe(CountMonths::class);
    }
}

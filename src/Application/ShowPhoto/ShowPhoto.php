<?php

declare(strict_types=1);

namespace App\Application\ShowPhoto;

use App\Application\ShowPhoto\Component\FindPhoto;
use App\Application\ShowPhoto\Data\PhotoQuery;
use App\Domain\NoSuchPhoto;
use App\Domain\Photo;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: one photo. */
final readonly class ShowPhoto
{
    /** @return Pipeline<PhotoQuery, Photo, NoSuchPhoto|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PhotoQuery::class, 'Show photo')
            ->pipe(FindPhoto::class);
    }
}

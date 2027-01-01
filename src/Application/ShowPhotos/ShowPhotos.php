<?php

declare(strict_types=1);

namespace App\Application\ShowPhotos;

use App\Application\ShowPhotos\Component\FindThem;
use App\Application\ShowPhotos\Data\PhotosByIdQuery;
use App\Application\ShowPhotos\Data\PhotosInOrder;
use App\Domain\TooManyPhotos;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: many photos by their ids, such as those of a trip. */
final readonly class ShowPhotos
{
    /** @return Pipeline<PhotosByIdQuery, PhotosInOrder, TooManyPhotos|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PhotosByIdQuery::class, 'Show photos')
            ->pipe(FindThem::class);
    }
}

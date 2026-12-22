<?php

declare(strict_types=1);

namespace App\Application\ListPhotos;

use App\Application\ListPhotos\Component\FindPage;
use App\Application\ListPhotos\Data\PhotosQuery;
use App\Application\ListPhotos\ReadModel\PhotoPage;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: a page of photos. */
final readonly class ListPhotos
{
    /** @return Pipeline<PhotosQuery, PhotoPage, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PhotosQuery::class, 'List photos')
            ->pipe(FindPage::class);
    }
}

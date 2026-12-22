<?php

declare(strict_types=1);

namespace App\Application\ListPhotos\Component;

use App\Application\ListPhotos\Data\PhotosQuery;
use App\Application\ListPhotos\ReadModel\ListedPhotos;
use App\Application\ListPhotos\ReadModel\PhotoPage;

/** The page asked for. The store can be down: that throws. */
final readonly class FindPage
{
    public function __construct(private ListedPhotos $photos)
    {
    }

    public function __invoke(PhotosQuery $query): PhotoPage
    {
        return $this->photos->page($query->filter, $query->first, $query->after);
    }
}

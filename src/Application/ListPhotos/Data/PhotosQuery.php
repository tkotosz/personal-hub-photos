<?php

declare(strict_types=1);

namespace App\Application\ListPhotos\Data;

use App\Application\ListPhotos\ReadModel\PhotoFilter;

/** The query: a page of the photos the filter names. */
final readonly class PhotosQuery
{
    /** @param int<1, 100> $first */
    public function __construct(public PhotoFilter $filter, public int $first = 20, public ?string $after = null)
    {
    }
}

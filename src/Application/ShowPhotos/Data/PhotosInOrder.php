<?php

declare(strict_types=1);

namespace App\Application\ShowPhotos\Data;

use App\Domain\Photo;

/** The photos in the order they were asked for. */
final readonly class PhotosInOrder
{
    /** @param list<?Photo> $photos null in place of one that is not there */
    public function __construct(public array $photos)
    {
    }
}

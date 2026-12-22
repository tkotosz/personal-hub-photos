<?php

declare(strict_types=1);

namespace App\Application\ListPhotos\ReadModel;

use App\Domain\Photo;

/** A page of photos, the latest taken first: whether more follow, and how many there are in all. */
final readonly class PhotoPage
{
    /** @param list<Photo> $photos */
    public function __construct(public array $photos, public bool $hasNextPage, public int $totalCount)
    {
    }
}

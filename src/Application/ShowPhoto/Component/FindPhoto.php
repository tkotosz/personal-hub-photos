<?php

declare(strict_types=1);

namespace App\Application\ShowPhoto\Component;

use App\Application\ShowPhoto\Data\PhotoQuery;
use App\Domain\NoSuchPhoto;
use App\Domain\Photo;
use App\Domain\Photos;

/** The photo, or that there is none. The store can be down: that throws. */
final readonly class FindPhoto
{
    public function __construct(private Photos $photos)
    {
    }

    public function __invoke(PhotoQuery $query): Photo|NoSuchPhoto
    {
        return $this->photos->get($query->id) ?? new NoSuchPhoto($query->id);
    }
}

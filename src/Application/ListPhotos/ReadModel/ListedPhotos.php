<?php

declare(strict_types=1);

namespace App\Application\ListPhotos\ReadModel;

use RuntimeException;

/** The photos as a list reads them. It can be down: that throws. */
interface ListedPhotos
{
    /**
     * Up to `$first` photos, the latest taken first, after the photo with the id given (from the start
     * when null).
     *
     * @param int<1, 100> $first
     * @throws RuntimeException the store is down
     */
    public function page(PhotoFilter $filter, int $first, ?string $afterId): PhotoPage;
}

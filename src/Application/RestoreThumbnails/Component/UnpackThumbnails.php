<?php

declare(strict_types=1);

namespace App\Application\RestoreThumbnails\Component;

use App\Application\RestoreThumbnails\Data\MissingThumbnails;
use App\Application\RestoreThumbnails\Data\Restored;
use App\Domain\Thumbnails;

/** Every pack unpacked. The hub's files can be out of reach: that throws. */
final readonly class UnpackThumbnails
{
    public function __construct(private Thumbnails $thumbnails)
    {
    }

    public function __invoke(MissingThumbnails $missing): Restored
    {
        return new Restored($this->thumbnails->restore());
    }
}

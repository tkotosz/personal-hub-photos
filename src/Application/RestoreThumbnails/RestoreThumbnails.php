<?php

declare(strict_types=1);

namespace App\Application\RestoreThumbnails;

use App\Application\RestoreThumbnails\Component\UnpackThumbnails;
use App\Application\RestoreThumbnails\Data\MissingThumbnails;
use App\Application\RestoreThumbnails\Data\Restored;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case for a server whose volume was lost: the thumbnails brought back from the hub's files. */
final readonly class RestoreThumbnails
{
    /** @return Pipeline<MissingThumbnails, Restored, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(MissingThumbnails::class, 'Restore thumbnails')
            ->pipe(UnpackThumbnails::class);
    }
}

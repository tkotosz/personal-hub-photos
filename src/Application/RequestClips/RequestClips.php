<?php

declare(strict_types=1);

namespace App\Application\RequestClips;

use App\Application\RequestClips\Component\FindVideos;
use App\Application\RequestClips\Component\SaveRequest;
use App\Application\RequestClips\Data\RequestedVideos;
use App\Application\RequestClips\Data\VideosToPlay;
use App\Domain\NoSuchPhoto;
use App\Domain\TooManyPhotos;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: clips of videos are wanted. A process of its own makes them (`MakeClip`). */
final readonly class RequestClips
{
    /** @return Pipeline<VideosToPlay, RequestedVideos, TooManyPhotos|NoSuchPhoto|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(VideosToPlay::class, 'Request clips')
            ->pipe(FindVideos::class)
            ->pipe(SaveRequest::class);
    }
}

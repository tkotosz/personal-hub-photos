<?php

declare(strict_types=1);

namespace App\Application\RequestLargePictures;

use App\Application\RequestLargePictures\Component\FindPhotos;
use App\Application\RequestLargePictures\Component\SaveRequest;
use App\Application\RequestLargePictures\Data\PhotosToEnlarge;
use App\Application\RequestLargePictures\Data\RequestedPhotos;
use App\Domain\NoSuchPhoto;
use App\Domain\TooManyPhotos;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: photos are wanted large. The importer makes the pictures (`MakeLargePicture`). */
final readonly class RequestLargePictures
{
    /** @return Pipeline<PhotosToEnlarge, RequestedPhotos, TooManyPhotos|NoSuchPhoto|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PhotosToEnlarge::class, 'Request large pictures')
            ->pipe(FindPhotos::class)
            ->pipe(SaveRequest::class);
    }
}

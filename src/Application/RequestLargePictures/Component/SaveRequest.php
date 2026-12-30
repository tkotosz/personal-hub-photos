<?php

declare(strict_types=1);

namespace App\Application\RequestLargePictures\Component;

use App\Application\RequestLargePictures\Data\RequestedPhotos;
use App\Domain\LargePictures;
use App\Domain\Photo;
use Psr\Clock\ClockInterface;

/** Keeps which photos are wanted large. The store can be down: that throws. */
final readonly class SaveRequest
{
    public function __construct(private LargePictures $pictures, private ClockInterface $clock)
    {
    }

    public function __invoke(RequestedPhotos $requested): RequestedPhotos
    {
        $this->pictures->want(
            array_map(static fn (Photo $photo): string => $photo->id, $requested->photos),
            $this->clock->now(),
        );

        return $requested;
    }
}

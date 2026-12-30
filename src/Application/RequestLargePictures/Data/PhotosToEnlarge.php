<?php

declare(strict_types=1);

namespace App\Application\RequestLargePictures\Data;

/** The command: the photos with these ids are wanted large. */
final readonly class PhotosToEnlarge
{
    /** @param list<string> $ids */
    public function __construct(public array $ids)
    {
    }
}

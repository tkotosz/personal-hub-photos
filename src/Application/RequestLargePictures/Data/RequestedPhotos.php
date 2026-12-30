<?php

declare(strict_types=1);

namespace App\Application\RequestLargePictures\Data;

use App\Domain\Photo;

/** The photos asked for, each once, in the order they were asked for. */
final readonly class RequestedPhotos
{
    /** @param list<Photo> $photos */
    public function __construct(public array $photos)
    {
    }
}

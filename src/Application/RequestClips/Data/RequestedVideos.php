<?php

declare(strict_types=1);

namespace App\Application\RequestClips\Data;

use App\Domain\Photo;

/** What was asked for, each once, in the order it was asked for; also what gets no clip: photos, too long videos. */
final readonly class RequestedVideos
{
    /** @param list<Photo> $photos */
    public function __construct(public array $photos)
    {
    }
}

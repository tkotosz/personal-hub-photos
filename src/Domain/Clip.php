<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** The clip of a video: a copy of it that every browser plays. Not the clip of a motion photo (`OriginalRole::Clip`). */
final readonly class Clip
{
    /** @param string|null $fileId its id in the hub's files; null until it is made */
    #[NoThrow]
    public function __construct(public ClipState $state, public ?string $fileId = null)
    {
    }
}

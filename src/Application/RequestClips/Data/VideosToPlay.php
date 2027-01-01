<?php

declare(strict_types=1);

namespace App\Application\RequestClips\Data;

/** The command: clips of the videos with these ids are wanted. */
final readonly class VideosToPlay
{
    /** @param list<string> $ids */
    public function __construct(public array $ids)
    {
    }
}

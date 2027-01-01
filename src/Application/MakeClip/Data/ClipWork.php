<?php

declare(strict_types=1);

namespace App\Application\MakeClip\Data;

use App\Domain\WantedClip;

/** What to do next: the clip to make (null: none waits). */
final readonly class ClipWork
{
    public function __construct(public ?WantedClip $wanted)
    {
    }
}

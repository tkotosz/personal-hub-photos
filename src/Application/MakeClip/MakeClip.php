<?php

declare(strict_types=1);

namespace App\Application\MakeClip;

use App\Application\MakeClip\Component\FindClip;
use App\Application\MakeClip\Component\MakeIt;
use App\Application\MakeClip\Data\ClipProgress;
use App\Application\MakeClip\Data\NextClip;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case behind `clips:run`: one of the clips that are wanted, made and kept. */
final readonly class MakeClip
{
    /** @return Pipeline<NextClip, ClipProgress, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NextClip::class, 'Make clip')
            ->pipe(FindClip::class)
            ->pipe(MakeIt::class);
    }
}

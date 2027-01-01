<?php

declare(strict_types=1);

namespace App\Application\MakeClip\Component;

use App\Application\MakeClip\Data\ClipProgress;
use App\Application\MakeClip\Data\ClipStep;
use App\Application\MakeClip\Data\ClipWork;
use App\Domain\ClipFiles;
use App\Domain\ClipMaker;
use App\Domain\Clips;
use App\Domain\NoClip;
use App\Domain\NoRoom;
use App\Domain\WantedClip;
use Psr\Clock\ClockInterface;

/**
 * The original fetched, its clip made and kept. What it needs can be out of reach before the work began: that
 * throws, and is no failure. A clip that could not be kept is one: the work was for nothing.
 */
final readonly class MakeIt
{
    public function __construct(
        private Clips $clips,
        private ClipFiles $files,
        private ClipMaker $maker,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(ClipWork $work): ClipProgress
    {
        if ($work->wanted === null) {
            return new ClipProgress(ClipStep::Nothing);
        }
        try {
            return $this->make($work->wanted);
        } finally {
            $this->files->clear();
        }
    }

    private function make(WantedClip $wanted): ClipProgress
    {
        $original = $this->files->fetch($wanted);
        if ($original instanceof NoRoom) {
            $this->clips->hadNoRoom($wanted, $this->clock->now());

            return new ClipProgress(
                ClipStep::NoRoom,
                $wanted->photoId,
                "it needs $original->needed bytes on the disk, and $original->bytes are free",
            );
        }
        $clip = $original === null
            ? new NoClip("its file is not in the hub's files any more")
            : $this->maker->make($original);
        $kept = $clip instanceof NoClip ? $clip : $this->files->keep($wanted->photoId, $clip);
        if ($kept instanceof NoClip) {
            $this->clips->failed($wanted, $kept->why);

            return new ClipProgress(ClipStep::Failed, $wanted->photoId, $kept->why);
        }
        $this->clips->made($wanted, $kept);

        return new ClipProgress(ClipStep::Made, $wanted->photoId);
    }
}

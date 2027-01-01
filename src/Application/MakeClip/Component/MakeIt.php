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
use App\Domain\WantedClip;

/** The original fetched, its clip made and kept. What it needs can be out of reach: that throws, and is no failure. */
final readonly class MakeIt
{
    public function __construct(private Clips $clips, private ClipFiles $files, private ClipMaker $maker)
    {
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
        $clip = $original === null
            ? new NoClip("its file is not in the hub's files any more")
            : $this->maker->make($original);
        if ($clip instanceof NoClip) {
            $this->clips->failed($wanted, $clip->why);

            return new ClipProgress(ClipStep::Failed, $wanted->photoId, $clip->why);
        }
        $this->clips->made($wanted, $this->files->keep($wanted->photoId, $clip));

        return new ClipProgress(ClipStep::Made, $wanted->photoId);
    }
}

<?php

declare(strict_types=1);

namespace App\Application\MakeLargePicture\Component;

use App\Application\MakeLargePicture\Data\PictureProgress;
use App\Application\MakeLargePicture\Data\PictureStep;
use App\Application\MakeLargePicture\Data\PictureWork;
use App\Domain\LargePictureFiles;
use App\Domain\LargePictures;
use App\Domain\Pictures;
use App\Domain\WantedPicture;

/** The original fetched, its large picture made and kept. What it needs can be out of reach: that throws. */
final readonly class MakePicture
{
    public function __construct(
        private LargePictures $pictures,
        private LargePictureFiles $files,
        private Pictures $tools,
    ) {
    }

    public function __invoke(PictureWork $work): PictureProgress
    {
        if ($work->wanted === null) {
            return new PictureProgress(PictureStep::Nothing);
        }
        try {
            return $this->make($work->wanted);
        } finally {
            $this->files->clear();
        }
    }

    private function make(WantedPicture $wanted): PictureProgress
    {
        $original = $this->files->fetch($wanted);
        if ($original === null) {
            return $this->failed($wanted, "its file is not in the hub's files any more");
        }
        $webp = $this->tools->large($original);
        if ($webp === null) {
            return $this->failed($wanted, 'its file could not be read');
        }
        $this->pictures->made($wanted, $this->files->keep($wanted->photoId, $webp));

        return new PictureProgress(PictureStep::Made, $wanted->photoId);
    }

    private function failed(WantedPicture $wanted, string $why): PictureProgress
    {
        $this->pictures->failed($wanted, $why);

        return new PictureProgress(PictureStep::Failed, $wanted->photoId, $why);
    }
}

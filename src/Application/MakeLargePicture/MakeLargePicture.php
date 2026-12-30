<?php

declare(strict_types=1);

namespace App\Application\MakeLargePicture;

use App\Application\MakeLargePicture\Component\FindPicture;
use App\Application\MakeLargePicture\Component\MakePicture;
use App\Application\MakeLargePicture\Data\NextPicture;
use App\Application\MakeLargePicture\Data\PictureProgress;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case behind the importer's other work: one of the large pictures that are wanted, made and kept. */
final readonly class MakeLargePicture
{
    /** @return Pipeline<NextPicture, PictureProgress, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NextPicture::class, 'Make large picture')
            ->pipe(FindPicture::class)
            ->pipe(MakePicture::class);
    }
}

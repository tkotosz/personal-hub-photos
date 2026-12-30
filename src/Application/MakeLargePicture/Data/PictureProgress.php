<?php

declare(strict_types=1);

namespace App\Application\MakeLargePicture\Data;

/** The step that was done, for which photo, and why its picture could not be made. */
final readonly class PictureProgress
{
    public function __construct(public PictureStep $step, public string $photoId = '', public string $why = '')
    {
    }
}

<?php

declare(strict_types=1);

namespace App\Application\MakeLargePicture\Data;

enum PictureStep
{
    /** no picture waits */
    case Nothing;
    case Made;
    case Failed;
}

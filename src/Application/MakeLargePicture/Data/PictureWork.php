<?php

declare(strict_types=1);

namespace App\Application\MakeLargePicture\Data;

use App\Domain\WantedPicture;

/** What to do next: the picture to make (null: none waits). */
final readonly class PictureWork
{
    public function __construct(public ?WantedPicture $wanted)
    {
    }
}

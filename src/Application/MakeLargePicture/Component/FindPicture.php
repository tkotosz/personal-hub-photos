<?php

declare(strict_types=1);

namespace App\Application\MakeLargePicture\Component;

use App\Application\MakeLargePicture\Data\NextPicture;
use App\Application\MakeLargePicture\Data\PictureWork;
use App\Domain\LargePictures;
use Psr\Clock\ClockInterface;

/** The next picture to make. The store can be down: that throws. */
final readonly class FindPicture
{
    public function __construct(private LargePictures $pictures, private ClockInterface $clock)
    {
    }

    public function __invoke(NextPicture $next): PictureWork
    {
        return new PictureWork($this->pictures->next($this->clock->now()));
    }
}

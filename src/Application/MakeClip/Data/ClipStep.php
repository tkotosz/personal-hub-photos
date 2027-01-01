<?php

declare(strict_types=1);

namespace App\Application\MakeClip\Data;

enum ClipStep
{
    /** no clip waits */
    case Nothing;
    case Made;
    case Failed;
    /** the disk has no room for it now */
    case NoRoom;
}

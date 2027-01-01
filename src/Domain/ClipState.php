<?php

declare(strict_types=1);

namespace App\Domain;

/** How far the clip of a video is. */
enum ClipState: string
{
    /** nobody asked for it */
    case None = 'NONE';
    /** it is being made, or will be */
    case Waiting = 'WAITING';
    /** none could be made; asked for again, it is tried again */
    case Failed = 'FAILED';
    case Ready = 'READY';
    /** the video is longer than `Clips::LONGEST`, so it gets none */
    case TooLong = 'TOO_LONG';
}

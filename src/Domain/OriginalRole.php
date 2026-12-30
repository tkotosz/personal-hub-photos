<?php

declare(strict_types=1);

namespace App\Domain;

/** What a file is to its photo. */
enum OriginalRole: string
{
    /** the photo or video itself, as it was taken */
    case Own = 'own';
    /** the copy Google Photos made of it when it was edited */
    case Edited = 'edited';
    /** the clip of a motion photo */
    case Clip = 'clip';
}

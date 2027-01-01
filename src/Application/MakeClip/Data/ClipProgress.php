<?php

declare(strict_types=1);

namespace App\Application\MakeClip\Data;

/** The step that was done, for which video, and why its clip could not be made. */
final readonly class ClipProgress
{
    public function __construct(public ClipStep $step, public string $photoId = '', public string $why = '')
    {
    }
}

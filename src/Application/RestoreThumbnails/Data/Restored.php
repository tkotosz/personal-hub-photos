<?php

declare(strict_types=1);

namespace App\Application\RestoreThumbnails\Data;

/** How many thumbnails were missing and are here again. */
final readonly class Restored
{
    public function __construct(public int $count)
    {
    }
}

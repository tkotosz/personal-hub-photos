<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** A file the hub's files did not take, and would not take the next time either (one that is too large). */
final readonly class RefusedFile
{
    #[NoThrow]
    public function __construct(public string $sha256, public string $path, public string $why)
    {
    }
}

<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** A file that is in the hub's files, whole: its checksum there was compared. */
final readonly class StoredFile
{
    #[NoThrow]
    public function __construct(public string $sha256, public string $path, public string $fileId)
    {
    }
}

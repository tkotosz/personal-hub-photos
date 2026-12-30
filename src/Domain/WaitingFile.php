<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** A photo's or video's file read during an import whose metadata was not found yet. */
final readonly class WaitingFile
{
    /** @param string $sha256 the checksum its original is known by */
    #[NoThrow]
    public function __construct(
        public string $folder,
        public string $name,
        public Picture $picture,
        public string $sha256,
    ) {
    }

    /** a file that was a part of its own, in no folder */
    #[NoThrow]
    public function isLoose(): bool
    {
        return $this->folder === '';
    }
}

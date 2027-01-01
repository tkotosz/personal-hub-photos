<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** A clip to make: of which video, and of which of its originals (the one Google Photos shows). */
final readonly class WantedClip
{
    /**
     * @param string $fileId the original's id in the hub's files
     * @param string $fileName its name there; the ending says what it is
     * @param int $bytes its size
     */
    #[NoThrow]
    public function __construct(
        public string $photoId,
        public string $sha256,
        public string $fileId,
        public string $fileName,
        public int $bytes,
    ) {
    }
}

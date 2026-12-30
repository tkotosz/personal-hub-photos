<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** A large picture to make: of which photo, and of which of its originals (the one Google Photos shows). */
final readonly class WantedPicture
{
    /**
     * @param string $fileId the original's id in the hub's files
     * @param string $fileName its name there; the ending says what it is
     */
    #[NoThrow]
    public function __construct(
        public string $photoId,
        public string $sha256,
        public string $fileId,
        public string $fileName,
    ) {
    }
}

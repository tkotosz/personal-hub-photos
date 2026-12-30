<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use Tkotosz\NoThrow\NoThrow;

/** The import of one Takeout, and how far it is. */
final readonly class Import
{
    /**
     * @param non-empty-string $id a UUIDv7, given by the store
     * @param string $directory in the hub's files, `photos/imports/…`
     * @param bool $deletesTakeout whether the directory is deleted once everything in it was read
     * @param array<string, string> $failedParts why each part that could not be read failed, by its path
     * @param int $newPhotos the photos this import brought first
     * @param int $photos the photos in this import, new and known
     * @param int $withoutThumbnail those of them nothing could be made a thumbnail of (yet)
     * @param int $newOriginals the files this import stored in the hub's files
     * @param int $originals the files in this import that are in the hub's files, new and known
     */
    #[NoThrow]
    public function __construct(
        public string $id,
        public string $directory,
        public bool $deletesTakeout,
        public DateTimeImmutable $requestedAt,
        public int $parts,
        public int $partsRead = 0,
        public array $failedParts = [],
        public int $newPhotos = 0,
        public int $photos = 0,
        public int $withoutThumbnail = 0,
        public ?ImportReport $report = null,
        public ?DateTimeImmutable $finishedAt = null,
        public int $newOriginals = 0,
        public int $originals = 0,
    ) {
    }
}

<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use Tkotosz\NoThrow\NoThrow;

/** A photo or a video in Google Photos, as the hub knows it. */
final readonly class Photo
{
    /**
     * @param non-empty-string $id a UUIDv7, given by the store
     * @param list<string> $people the names Google recognized on it
     */
    #[NoThrow]
    public function __construct(
        public string $id,
        public PhotoLink $link,
        public string $fileName,
        public DateTimeImmutable $takenAt,
        public ?Position $position,
        public ?string $description,
        public array $people,
        public Picture $picture,
    ) {
    }
}

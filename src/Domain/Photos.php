<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use RuntimeException;

/** Where photos are kept. It can be down, as a database can: that throws. */
interface Photos
{
    /** how many can be read at once by their ids */
    public const int MOST = 200;

    /**
     * Keeps what Google says about a photo: a new photo, or, when its link is known, the new state of
     * that one (its picture stays). Under another link of a photo (`SamePhotos`) only the import is kept.
     *
     * @return non-empty-string the photo's id
     * @throws RuntimeException the store is down
     */
    public function keep(GoogleMetadata $metadata, string $importId, DateTimeImmutable $at): string;

    /**
     * Keeps what a photo's own file says, in place of what was kept before.
     *
     * @throws RuntimeException the store is down
     */
    public function keepPicture(string $id, Picture $picture): void;

    /** @throws RuntimeException the store is down */
    public function get(string $id): ?Photo;

    /**
     * Many at once.
     *
     * @param list<string> $ids
     * @return array<string, Photo> those that are there, by id
     * @throws RuntimeException the store is down
     */
    public function of(array $ids): array;
}

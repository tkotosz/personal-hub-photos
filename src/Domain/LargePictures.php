<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use RuntimeException;

/**
 * Which photos are wanted large, and the picture each has. It is made of what Google Photos shows: the
 * edited copy, or else the photo's own file. It can be down: that throws.
 */
interface LargePictures
{
    /** how many can be asked for at once */
    public const int MOST = 50;

    /** minutes until one that was broken off is given out again, so it holds up no other */
    public const int WAIT = 10;

    /**
     * Keeps that these photos are wanted large. One that is wanted already stays as it is; one no
     * picture could be made of is tried again.
     *
     * @param list<string> $photoIds
     * @throws RuntimeException the store is down
     */
    public function want(array $photoIds, DateTimeImmutable $at): void;

    /**
     * The next picture to make, marked as begun: the one asked for first. A photo whose original is not
     * in the hub's files yet waits for it. One whose original is another by now is made again, but only
     * while no import runs: the edited copy can be in a later part than the photo.
     *
     * @throws RuntimeException the store is down
     */
    public function next(DateTimeImmutable $at): ?WantedPicture;

    /**
     * @param string $fileId the picture's id in the hub's files
     * @throws RuntimeException the store is down
     */
    public function made(WantedPicture $wanted, string $fileId): void;

    /**
     * No picture can be made of this original.
     *
     * @throws RuntimeException the store is down
     */
    public function failed(WantedPicture $wanted, string $why): void;

    /**
     * @param list<string> $photoIds
     * @return array<string, string> the id of each one's large picture in the hub's files, by the photo's id; without
     *     those that have none (yet)
     * @throws RuntimeException the store is down
     */
    public function filesOf(array $photoIds): array;
}

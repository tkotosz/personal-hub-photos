<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use RuntimeException;

/**
 * Of which videos a clip is wanted, and the clip each has. It is made of what Google Photos shows, as a large
 * picture is. It can be down: that throws.
 */
interface Clips
{
    /** how many can be asked for at once */
    public const int MOST = 50;

    /** seconds; a longer video gets no clip */
    public const int LONGEST = 900;

    /** how often a clip is tried before it counts as failed */
    public const int TRIES = 3;

    /** minutes until one that failed or was broken off is given out again */
    public const int WAIT = 5;

    /** minutes until one the disk had no room for is given out again */
    public const int WAIT_FOR_ROOM = 60;

    /**
     * Keeps that these videos are wanted as clips. One that is wanted already stays as it is; one that
     * failed is tried again.
     *
     * @param list<string> $photoIds
     * @throws RuntimeException the store is down
     */
    public function want(array $photoIds, DateTimeImmutable $at): void;

    /**
     * The next clip to make, marked as begun: one that was not tried yet before one that was, then the one
     * asked for first. A video waits for its original, and has its clip made again of another one, as in
     * `LargePictures::next()`. One process makes the clips: while it does, no other is given any.
     *
     * @throws RuntimeException the store is down
     */
    public function next(DateTimeImmutable $at): ?WantedClip;

    /**
     * @param string $fileId the clip's id in the hub's files
     * @throws RuntimeException the store is down
     */
    public function made(WantedClip $wanted, string $fileId): void;

    /**
     * It went wrong once more. After `TRIES` times this original gets no clip.
     *
     * @throws RuntimeException the store is down
     */
    public function failed(WantedClip $wanted, string $why): void;

    /**
     * The disk had no room for it: it waits for `WAIT_FOR_ROOM` minutes, and nothing is counted.
     *
     * @throws RuntimeException the store is down
     */
    public function hadNoRoom(WantedClip $wanted, DateTimeImmutable $at): void;

    /**
     * The clips of videos that are not too long for one.
     *
     * @param list<string> $photoIds
     * @return array<string, Clip> by the photo's id; without those nobody asked for (`ClipState::None`)
     * @throws RuntimeException the store is down
     */
    public function of(array $photoIds): array;
}

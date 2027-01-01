<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** What is known of the originals: where each belongs and is, and whose it is. It can be down: that throws. */
interface Originals
{
    /** @throws RuntimeException the store is down */
    public function get(string $sha256): ?Original;

    /**
     * Whether another original belongs at a path, or is still there.
     *
     * @throws RuntimeException the store is down
     */
    public function isTaken(string $path, string $sha256): bool;

    /**
     * Keeps that an import holds this file, and where it belongs. Where a known one is stays as it was.
     *
     * @throws RuntimeException the store is down
     */
    public function keep(string $sha256, int $bytes, OriginalPlace $place, string $importId): void;

    /**
     * Keeps where the file is in the hub's files now.
     *
     * @throws RuntimeException the store is down
     */
    public function stored(string $sha256, string $path, string $fileId): void;

    /**
     * Keeps whose file it is, as the import says.
     *
     * @throws RuntimeException the store is down
     */
    public function belongs(string $sha256, PhotoFile $to, string $importId): void;

    /**
     * What Google Photos shows of a photo: its edited copy when the latest import with the photo's
     * files had one, or else its own file. Null when neither is known.
     *
     * @throws RuntimeException the store is down
     */
    public function shownOf(string $photoId): ?OriginalRole;

    /**
     * The file `shownOf()` tells of, among those that are stored. Null when none of the photo's is.
     *
     * @throws RuntimeException the store is down
     */
    public function shownFileOf(string $photoId): ?Original;
}

<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** The files large pictures are made of, and those they are kept in: all in the hub's files. */
interface LargePictureFiles
{
    /**
     * Copies an original to this machine. The copy stays until `clear()`.
     *
     * @return string|null the copy's path; null when the original is not in the hub's files any more
     * @throws RuntimeException the hub's files are out of reach
     */
    public function fetch(WantedPicture $wanted): ?string;

    /**
     * Keeps a photo's large picture, in place of the one it had.
     *
     * @param string $webp the picture
     * @return string its id in the hub's files
     * @throws RuntimeException the hub's files are out of reach
     */
    public function keep(string $photoId, string $webp): string;

    /** Deletes the copies on this machine. */
    public function clear(): void;
}

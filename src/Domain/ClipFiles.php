<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** The files clips are made of, and those they are kept in: all in the hub's files. */
interface ClipFiles
{
    /**
     * Copies an original to this machine's disk. The copy stays until `clear()`.
     *
     * @return string|null the copy's path; null when the original is not in the hub's files any more
     * @throws RuntimeException the hub's files are out of reach, or the disk has no room for the copy and its clip
     */
    public function fetch(WantedClip $wanted): ?string;

    /**
     * Keeps a video's clip, in place of the one it had.
     *
     * @param string $file the clip on this machine
     * @return string its id in the hub's files
     * @throws RuntimeException the hub's files are out of reach
     */
    public function keep(string $photoId, string $file): string;

    /** Deletes the copies and the clips on this machine, those of a process that was stopped too. */
    public function clear(): void;
}

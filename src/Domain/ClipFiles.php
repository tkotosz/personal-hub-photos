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
     * @return string|NoRoom|null the copy's path; null when the original is not in the hub's files any more
     * @throws RuntimeException the hub's files are out of reach
     */
    public function fetch(WantedClip $wanted): string|NoRoom|null;

    /**
     * Keeps a video's clip, in place of the one it had.
     *
     * @param string $file the clip on this machine
     * @return string|NoClip its id in the hub's files; why they did not take it
     */
    public function keep(string $photoId, string $file): string|NoClip;

    /** Deletes the copies and the clips on this machine, those of a process that was stopped too. */
    public function clear(): void;
}

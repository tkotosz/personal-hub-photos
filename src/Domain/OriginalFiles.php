<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/**
 * The originals' files in the hub's files. Storing one takes seconds, most of them waiting, so
 * several are under way at once: `store()` and `move()` only start, and what became of each is
 * given by `ended()` and `finish()`.
 */
interface OriginalFiles
{
    /** Forgets what an earlier step, which was broken off, had under way. */
    public function clear(): void;

    /**
     * Starts to store a file. The file may be deleted here as soon as this returns.
     *
     * @param string $file the file on this machine
     * @param string $path where to, in the hub's files
     * @throws RuntimeException the hub's files are out of reach
     */
    public function store(string $sha256, string $file, string $path): void;

    /**
     * Starts to move a stored file. One that is there already counts as moved.
     *
     * @throws RuntimeException the hub's files are out of reach
     */
    public function move(string $sha256, string $from, string $to): void;

    /** @return list<StoredFile|RefusedFile> what ended since it was last asked */
    public function ended(): array;

    /**
     * Waits for all that is under way.
     *
     * @return list<StoredFile|RefusedFile> what ended since it was last asked
     * @throws RuntimeException the hub's files are out of reach
     */
    public function finish(): array;
}

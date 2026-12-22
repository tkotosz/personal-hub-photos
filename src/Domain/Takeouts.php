<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** The Takeouts to import: directories in the service's folder of the hub's files (`photos/imports/…`). */
interface Takeouts
{
    /**
     * @return non-empty-list<TakeoutPart>|NoSuchDirectory by name
     * @throws RuntimeException the files are out of reach
     */
    public function parts(string $directory): array|NoSuchDirectory;

    /**
     * Fetches a part and gives its files to the reader; nothing of it stays on this machine.
     *
     * @throws RuntimeException the files are out of reach, or what the reader throws
     */
    public function read(TakeoutPart $part, TakeoutReader $reader): ?UnreadablePart;

    /**
     * Deletes the directory with its parts (restorable for 30 days, as the hub's files are).
     *
     * @throws RuntimeException the files are out of reach
     */
    public function delete(string $directory): void;
}

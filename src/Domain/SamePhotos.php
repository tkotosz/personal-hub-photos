<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use RuntimeException;

/**
 * The same photo under two links. An album is exported with links of its own, so a photo that came with an album and
 * with the export of its year would be here twice. It can be down: that throws.
 */
interface SamePhotos
{
    /**
     * Joins each photo that is new with this import to the one known before it, when both have the same file and were
     * taken at the same moment. The known photo stays, with its id, and gets the files and the picture of this import.
     * It has the link that came into Google Photos first: the library's, not the album's. It is known by the other one
     * too from then on (`Photos::keep()`).
     *
     * Photos that were known before the import are never joined, nor two that are both new.
     *
     * @return int how many were joined
     * @throws RuntimeException the store is down
     */
    public function join(string $importId, DateTimeImmutable $at): int;
}

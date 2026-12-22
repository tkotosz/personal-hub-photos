<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use RuntimeException;

/**
 * The imports, their parts, and, while one runs, what is known of its files: which metadata file
 * describes which photo, and the files still waiting for theirs. It can be down: that throws.
 */
interface Imports
{
    /** how often a part is tried before it counts as failed */
    public const int ATTEMPTS = 5;

    /**
     * Starts an import of a directory. One of the same directory that is not finished is given back as
     * it is; a finished one with failed parts goes on with those; otherwise a new one starts.
     *
     * @param non-empty-list<TakeoutPart> $parts
     * @throws RuntimeException the store is down
     */
    public function start(string $directory, array $parts, bool $deletesTakeout, DateTimeImmutable $at): Import;

    /**
     * The oldest import that is not finished.
     *
     * @throws RuntimeException the store is down
     */
    public function unfinished(): ?Import;

    /**
     * The next part of an import to read, counted as tried; null when none is left. One tried
     * `ATTEMPTS` times without an end (the process was stopped each time) is marked as failed.
     *
     * @throws RuntimeException the store is down
     */
    public function nextPart(string $importId): ?TakeoutPart;

    /** @throws RuntimeException the store is down */
    public function partRead(string $importId, TakeoutPart $part, DateTimeImmutable $at): void;

    /** @throws RuntimeException the store is down */
    public function partFailed(string $importId, TakeoutPart $part, string $why): void;

    /** @throws RuntimeException the store is down */
    public function describes(string $importId, string $folder, string $metadata, string $title, string $photoId): void;

    /**
     * The photo a metadata file of this import describes.
     *
     * @throws RuntimeException the store is down
     */
    public function photoDescribedBy(string $importId, string $folder, string $metadata): ?string;

    /**
     * The photo described by the only metadata file of the folder whose name starts so.
     *
     * @throws RuntimeException the store is down
     */
    public function photoDescribedByStart(string $importId, string $folder, string $start): ?string;

    /**
     * The only photo of this import that was uploaded with this name.
     *
     * @throws RuntimeException the store is down
     */
    public function photoTitled(string $importId, string $title): ?string;

    /** @throws RuntimeException the store is down */
    public function wait(string $importId, WaitingFile $file): void;

    /**
     * Takes the file waiting for this metadata file, if there is one: it waits no longer.
     *
     * @throws RuntimeException the store is down
     */
    public function takeWaitingFor(string $importId, string $folder, string $metadata): ?WaitingFile;

    /**
     * @return list<WaitingFile> by folder and name
     * @throws RuntimeException the store is down
     */
    public function waiting(string $importId): array;

    /**
     * Ends an import, and announces it (`photos.import.finished`, and a notification for the owner) in
     * the same transaction. What was known of its files is dropped, unless a part failed: a later
     * start goes on with those.
     *
     * @throws RuntimeException the store is down
     */
    public function finish(string $importId, ImportReport $report, DateTimeImmutable $at): Import;

    /**
     * @param int<1, 100> $first
     * @return list<Import> newest first
     * @throws RuntimeException the store is down
     */
    public function latest(int $first): array;
}

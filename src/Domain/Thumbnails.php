<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** The thumbnails, each known by an id made from its content: the same picture is kept once. */
interface Thumbnails
{
    /**
     * @param string $webp the picture
     * @return non-empty-string its id
     * @throws RuntimeException it could not be written
     */
    public function keep(string $webp): string;

    /**
     * @return string|null the picture (WebP); null when there is none with this id
     * @throws RuntimeException it could not be read
     */
    public function get(string $id): ?string;

    /**
     * Copies thumbnails, packed as one file, to the hub's files, from which `restore()` brings them back.
     *
     * @param list<string> $ids
     * @param string $pack the pack's name; one of the same name is replaced
     * @throws RuntimeException the files are out of reach
     */
    public function backUp(array $ids, string $pack): void;

    /**
     * Every thumbnail of every pack, written here again.
     *
     * @return int how many were missing here
     * @throws RuntimeException the files are out of reach, or a pack is damaged
     */
    public function restore(): int;
}

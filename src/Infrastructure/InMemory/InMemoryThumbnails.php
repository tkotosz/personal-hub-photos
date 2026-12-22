<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Thumbnails;

/** The thumbnails in memory, for the application tests. */
final class InMemoryThumbnails implements Thumbnails
{
    /** @var array<string, string> by id */
    private array $thumbnails = [];

    /** @var array<string, array<string, string>> the packs' thumbnails, by id */
    private array $packs = [];

    public function keep(string $webp): string
    {
        $id = hash('xxh128', $webp);
        $this->thumbnails[$id] = $webp;

        return $id;
    }

    public function get(string $id): ?string
    {
        return $this->thumbnails[$id] ?? null;
    }

    public function backUp(array $ids, string $pack): void
    {
        $this->packs[$pack] = array_intersect_key($this->thumbnails, array_flip($ids));
    }

    public function restore(): int
    {
        $missing = 0;
        foreach ($this->packs as $thumbnails) {
            $missing += count(array_diff_key($thumbnails, $this->thumbnails));
            $this->thumbnails += $thumbnails;
        }

        return $missing;
    }

    /** The server's volume lost. */
    public function lose(): void
    {
        $this->thumbnails = [];
    }
}

<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\LargePictureFiles;
use App\Domain\WantedPicture;
use RuntimeException;

/** The files of the large pictures in memory, for the application tests: a copy's path is only its name. */
final class InMemoryLargePictureFiles implements LargePictureFiles
{
    /** @var array<string, string> the pictures kept, by their id */
    private array $pictures = [];

    /** @var array<string, true> the names of the originals somebody deleted */
    public array $deleted = [];

    public bool $isDown = false;

    /** how many pictures were kept */
    public int $kept = 0;

    public function fetch(WantedPicture $wanted): ?string
    {
        if ($this->isDown) {
            throw new RuntimeException('The files are out of reach');
        }

        return isset($this->deleted[$wanted->fileName]) ? null : $wanted->fileName;
    }

    public function keep(string $photoId, string $webp): string
    {
        ++$this->kept;
        $this->pictures["large-$photoId"] = $webp;

        return "large-$photoId";
    }

    public function clear(): void
    {
    }

    public function get(string $id): ?string
    {
        return $this->pictures[$id] ?? null;
    }
}

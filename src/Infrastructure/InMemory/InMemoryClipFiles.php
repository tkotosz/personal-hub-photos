<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\ClipFiles;
use App\Domain\WantedClip;
use RuntimeException;

/** The files of the clips in memory, for the application tests: a file's path is only what it is. */
final class InMemoryClipFiles implements ClipFiles
{
    /** @var array<string, string> the clips kept, by their id */
    public array $clips = [];

    /** @var array<string, true> the names of the originals somebody deleted */
    public array $deleted = [];

    public bool $isDown = false;

    public function fetch(WantedClip $wanted): ?string
    {
        if ($this->isDown) {
            throw new RuntimeException('The files are out of reach');
        }

        return isset($this->deleted[$wanted->fileName]) ? null : $wanted->fileName;
    }

    public function keep(string $photoId, string $file): string
    {
        $this->clips["clip-$photoId"] = $file;

        return "clip-$photoId";
    }

    public function clear(): void
    {
    }
}

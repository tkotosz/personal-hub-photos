<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\ClipFiles;
use App\Domain\NoClip;
use App\Domain\NoRoom;
use App\Domain\WantedClip;
use RuntimeException;

/** The files of the clips in memory, for the application tests: a file's path is only what it is. */
final class InMemoryClipFiles implements ClipFiles
{
    /** @var array<string, string> the clips kept, by their id */
    public array $clips = [];

    /** @var array<string, true> the names of the originals somebody deleted */
    public array $deleted = [];

    /** @var array<string, true> the names of the originals the disk has no room for */
    public array $tooLarge = [];

    public bool $isDown = false;

    /** whether it takes no clip, as when the owner's space is full */
    public bool $takesNone = false;

    public function fetch(WantedClip $wanted): string|NoRoom|null
    {
        if ($this->isDown) {
            throw new RuntimeException('The files are out of reach');
        }
        if (isset($this->tooLarge[$wanted->fileName])) {
            return new NoRoom(0, $wanted->bytes);
        }

        return isset($this->deleted[$wanted->fileName]) ? null : $wanted->fileName;
    }

    public function keep(string $photoId, string $file): string|NoClip
    {
        if ($this->takesNone) {
            return new NoClip("the hub's files are full");
        }
        $this->clips["clip-$photoId"] = $file;

        return "clip-$photoId";
    }

    public function clear(): void
    {
    }
}

<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\ClipMaker;
use App\Domain\NoClip;

/** Clips told from a file's name alone, for the application tests: one with `damaged` in it gives none. */
final class NamedClips implements ClipMaker
{
    /** how many files were tried */
    public int $tried = 0;

    public function make(string $path): string|NoClip
    {
        ++$this->tried;

        return str_contains($path, 'damaged') ? new NoClip('it is damaged') : "clip of $path";
    }
}

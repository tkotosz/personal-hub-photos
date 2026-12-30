<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\PhotoKind;
use App\Domain\Picture;
use App\Domain\Pictures;
use App\Domain\ReadPicture;

/** Pictures told from a file's name alone, for the application tests: one with `damaged` in it says nothing. */
final class NamedPictures implements Pictures
{
    /** how many files were read */
    public int $read = 0;

    public function read(string $path): ReadPicture
    {
        ++$this->read;
        $kind = PhotoKind::ofFile($path);

        return str_contains($path, 'damaged')
            ? new ReadPicture(new Picture($kind), null)
            : new ReadPicture(
                new Picture($kind, 4000, 3000, $kind === PhotoKind::Video ? 12.5 : null, 'Example One'),
                "thumbnail of $path",
            );
    }

    public function large(string $path): ?string
    {
        return str_contains($path, 'damaged') ? null : "large picture of $path";
    }
}

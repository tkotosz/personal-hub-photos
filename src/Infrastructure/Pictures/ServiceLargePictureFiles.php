<?php

declare(strict_types=1);

namespace App\Infrastructure\Pictures;

use App\Domain\LargePictureFiles;
use App\Domain\WantedPicture;
use App\Infrastructure\HubFiles;

/** The files of the large pictures in the hub's files: `photos/large/<photo's id>.webp`. */
final readonly class ServiceLargePictureFiles implements LargePictureFiles
{
    public function __construct(private HubFiles $files)
    {
    }

    public function fetch(WantedPicture $wanted): ?string
    {
        return $this->files->fetch($wanted->fileId, $wanted->fileName);
    }

    public function keep(string $photoId, string $webp): string
    {
        return $this->files->store("photos/large/$photoId.webp", 'image/webp', $webp, hash('sha256', $webp));
    }

    public function clear(): void
    {
        $this->files->clear();
    }
}

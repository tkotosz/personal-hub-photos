<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** Reads photo and video files, and makes their thumbnails and large pictures. */
interface Pictures
{
    /** a thumbnail's longer side at most, in pixels */
    public const int THUMBNAIL_SIDE = 400;

    /** a large picture's */
    public const int LARGE_SIDE = 1600;

    /**
     * A file that is damaged, or of a kind nothing here reads, gives a picture that says nothing.
     *
     * @param string $path the file on this machine; its name says what it is
     * @throws RuntimeException the tools that read files are missing
     */
    public function read(string $path): ReadPicture;

    /**
     * The large picture of a file: of a video, a moment of it. Nothing of what the file says (where it was
     * taken, the camera) is in it.
     *
     * @param string $path the file on this machine; its name says what it is
     * @return string|null the picture (WebP); null when none can be made of the file
     * @throws RuntimeException the tools that read files are missing
     */
    public function large(string $path): ?string;
}

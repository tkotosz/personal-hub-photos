<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** Reads photo and video files, and makes their thumbnails. */
interface Pictures
{
    /** a thumbnail's longer side at most, in pixels */
    public const int THUMBNAIL_SIDE = 400;

    /**
     * A file that is damaged, or of a kind nothing here reads, gives a picture that says nothing.
     *
     * @param string $path the file on this machine; its name says what it is
     * @throws RuntimeException the tools that read files are missing
     */
    public function read(string $path): ReadPicture;
}

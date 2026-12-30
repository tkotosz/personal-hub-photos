<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** A photo's or video's file in a part of a Takeout. */
final readonly class TakeoutFile
{
    /**
     * @param string $folder the folder in the ZIP file; empty for a file that is a part of its own
     * @param string $path the file on this machine, there only while the reader has it
     * @param string $sha256 what it is known by: the same file can be in several folders
     */
    #[NoThrow]
    public function __construct(
        public string $folder,
        public string $name,
        public string $path,
        public string $sha256,
        public int $bytes,
    ) {
    }
}

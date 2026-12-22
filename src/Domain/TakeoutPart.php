<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** One file of a Takeout: a ZIP file, or a photo or video too large for one. */
final readonly class TakeoutPart
{
    /** @param string $path in the hub's files, `photos/imports/…` */
    #[NoThrow]
    public function __construct(public string $path, public int $bytes)
    {
    }

    #[NoThrow]
    public function name(): string
    {
        return basename($this->path);
    }

    #[NoThrow]
    public function isZip(): bool
    {
        return str_ends_with(strtolower($this->path), '.zip');
    }
}

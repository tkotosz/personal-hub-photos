<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** A file read: what it says, and the thumbnail made from it (WebP); null when none could be made. */
final readonly class ReadPicture
{
    #[NoThrow]
    public function __construct(public Picture $picture, public ?string $thumbnail)
    {
    }
}

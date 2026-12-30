<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** The photo a file belongs to, and what the file is to it. */
final readonly class PhotoFile
{
    #[NoThrow]
    public function __construct(public string $photoId, public OriginalRole $role)
    {
    }
}

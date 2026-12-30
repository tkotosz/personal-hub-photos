<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** More photos than can be asked for at once. */
final readonly class TooManyPhotos implements DomainError
{
    #[NoThrow]
    public function __construct(public int $photos, public int $most)
    {
    }
}

<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** No clip came of a file. */
final readonly class NoClip implements DomainError
{
    #[NoThrow]
    public function __construct(public string $why)
    {
    }
}

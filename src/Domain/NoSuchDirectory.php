<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** A directory that is not one of the service's imports, does not exist, or holds no file. */
final readonly class NoSuchDirectory implements DomainError
{
    #[NoThrow]
    public function __construct(public string $directory)
    {
    }
}

<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** This machine's disk has no room for a file and what is made of it. It can have some later. */
final readonly class NoRoom implements DomainError
{
    #[NoThrow]
    public function __construct(public int $bytes, public int $needed)
    {
    }
}

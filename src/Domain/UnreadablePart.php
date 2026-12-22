<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** A part of a Takeout that is gone or damaged. */
final readonly class UnreadablePart implements DomainError
{
    #[NoThrow]
    public function __construct(public string $why)
    {
    }
}

<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** A JSON file of a Takeout that describes no photo (an album's own file), or cannot be read as one. */
final readonly class NotAPhoto implements DomainError
{
    #[NoThrow]
    public function __construct(public string $why)
    {
    }
}

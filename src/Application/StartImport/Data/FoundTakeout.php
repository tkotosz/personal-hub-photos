<?php

declare(strict_types=1);

namespace App\Application\StartImport\Data;

use App\Domain\TakeoutPart;

/** A directory that holds a Takeout, with its parts. */
final readonly class FoundTakeout
{
    /** @param non-empty-list<TakeoutPart> $parts */
    public function __construct(public string $directory, public array $parts, public bool $deletesTakeout)
    {
    }
}

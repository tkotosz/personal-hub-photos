<?php

declare(strict_types=1);

namespace App\Application\StartImport\Data;

/** The command: the directory in the hub's files that holds a Takeout, and whether to delete it once it is imported. */
final readonly class TakeoutToImport
{
    public function __construct(public string $directory, public bool $deletesTakeout = false)
    {
    }
}

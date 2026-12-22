<?php

declare(strict_types=1);

namespace App\Application\ListImports\Data;

use App\Domain\Import;

/** The latest imports, newest first. */
final readonly class LatestImports
{
    /** @param list<Import> $imports */
    public function __construct(public array $imports)
    {
    }
}

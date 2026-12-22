<?php

declare(strict_types=1);

namespace App\Application\ListImports\Data;

/** The query: the latest imports. */
final readonly class ImportsQuery
{
    /** @param int<1, 100> $first */
    public function __construct(public int $first = 20)
    {
    }
}

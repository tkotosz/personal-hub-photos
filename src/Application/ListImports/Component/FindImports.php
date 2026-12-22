<?php

declare(strict_types=1);

namespace App\Application\ListImports\Component;

use App\Application\ListImports\Data\ImportsQuery;
use App\Application\ListImports\Data\LatestImports;
use App\Domain\Imports;

/** The latest imports. The store can be down: that throws. */
final readonly class FindImports
{
    public function __construct(private Imports $imports)
    {
    }

    public function __invoke(ImportsQuery $query): LatestImports
    {
        return new LatestImports($this->imports->latest($query->first));
    }
}

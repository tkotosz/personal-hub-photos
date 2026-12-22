<?php

declare(strict_types=1);

namespace App\Application\ListImports;

use App\Application\ListImports\Component\FindImports;
use App\Application\ListImports\Data\ImportsQuery;
use App\Application\ListImports\Data\LatestImports;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: the latest imports, and how far each is. */
final readonly class ListImports
{
    /** @return Pipeline<ImportsQuery, LatestImports, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ImportsQuery::class, 'List imports')
            ->pipe(FindImports::class);
    }
}

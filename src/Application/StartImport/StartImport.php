<?php

declare(strict_types=1);

namespace App\Application\StartImport;

use App\Application\StartImport\Component\FindParts;
use App\Application\StartImport\Component\SaveImport;
use App\Application\StartImport\Data\TakeoutToImport;
use App\Domain\Import;
use App\Domain\NoSuchDirectory;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a Takeout's directory looked at, its import started. The importer does the work (`ContinueImport`). */
final readonly class StartImport
{
    /** @return Pipeline<TakeoutToImport, Import, NoSuchDirectory|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(TakeoutToImport::class, 'Start import')
            ->pipe(FindParts::class)
            ->pipe(SaveImport::class);
    }
}

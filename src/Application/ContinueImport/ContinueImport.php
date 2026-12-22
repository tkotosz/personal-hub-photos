<?php

declare(strict_types=1);

namespace App\Application\ContinueImport;

use App\Application\ContinueImport\Component\DoWork;
use App\Application\ContinueImport\Component\FindWork;
use App\Application\ContinueImport\Data\NextStep;
use App\Application\ContinueImport\Data\Progress;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * The use case behind the importer: one step of the oldest unfinished import. A step reads one part;
 * the last one settles the files that have no metadata of their own and ends the import. Stopped in
 * the middle of a part, the part is read again, which changes nothing that was right.
 */
final readonly class ContinueImport
{
    /** @return Pipeline<NextStep, Progress, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NextStep::class, 'Continue import')
            ->pipe(FindWork::class)
            ->pipe(DoWork::class);
    }
}

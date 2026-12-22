<?php

declare(strict_types=1);

namespace App\Application\ContinueImport\Component;

use App\Application\ContinueImport\Data\NextStep;
use App\Application\ContinueImport\Data\Work;
use App\Domain\Imports;

/** The oldest unfinished import and its next part. The store can be down: that throws. */
final readonly class FindWork
{
    public function __construct(private Imports $imports)
    {
    }

    public function __invoke(NextStep $next): Work
    {
        $import = $this->imports->unfinished();

        return $import === null ? new Work() : new Work($import, $this->imports->nextPart($import->id));
    }
}

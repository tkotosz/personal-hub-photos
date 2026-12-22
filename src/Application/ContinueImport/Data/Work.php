<?php

declare(strict_types=1);

namespace App\Application\ContinueImport\Data;

use App\Domain\Import;
use App\Domain\TakeoutPart;

/** What to do next: the import (null: none waits), and its part to read (null: only its end is left). */
final readonly class Work
{
    public function __construct(public ?Import $import = null, public ?TakeoutPart $part = null)
    {
    }
}

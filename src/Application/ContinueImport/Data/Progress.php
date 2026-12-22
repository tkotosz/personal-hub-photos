<?php

declare(strict_types=1);

namespace App\Application\ContinueImport\Data;

/** The step that was done, and on what: the part's name, or the directory of the import that ended. */
final readonly class Progress
{
    public function __construct(public Step $step, public string $on = '')
    {
    }
}

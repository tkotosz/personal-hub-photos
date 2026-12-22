<?php

declare(strict_types=1);

namespace App\Application\ContinueImport\Component;

use App\Application\ContinueImport\Data\Progress;
use App\Application\ContinueImport\Data\Step;
use App\Application\ContinueImport\Data\Work;

/** The part read, or the import ended. What it needs can be out of reach: that throws. */
final readonly class DoWork
{
    public function __construct(private ReadPart $read, private EndImport $end)
    {
    }

    public function __invoke(Work $work): Progress
    {
        return match (true) {
            $work->import === null => new Progress(Step::Nothing),
            $work->part === null => ($this->end)($work->import),
            default => ($this->read)($work->import, $work->part),
        };
    }
}

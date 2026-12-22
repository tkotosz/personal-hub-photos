<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Importer;

use Turnout\Pipeline\Report;

/** A step of the importer done: answered Stop when the importer is asked to stop (Ctrl+C, SIGTERM). */
final readonly class StepDone implements Report
{
    public function __construct(public int $number)
    {
    }
}

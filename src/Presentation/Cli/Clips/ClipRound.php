<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Clips;

use Turnout\Pipeline\Report;

/** A round of `clips:run` done: answered Stop when it is asked to stop (Ctrl+C, SIGTERM). */
final readonly class ClipRound implements Report
{
    public function __construct(public int $number)
    {
    }
}

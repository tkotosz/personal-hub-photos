<?php

declare(strict_types=1);

namespace App\Application\ContinueImport\Data;

enum Step
{
    /** no import waits */
    case Nothing;
    case PartRead;
    case PartFailed;
    case Finished;
}

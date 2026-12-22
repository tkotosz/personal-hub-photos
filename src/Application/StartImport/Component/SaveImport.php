<?php

declare(strict_types=1);

namespace App\Application\StartImport\Component;

use App\Application\StartImport\Data\FoundTakeout;
use App\Domain\Import;
use App\Domain\Imports;
use Psr\Clock\ClockInterface;

/** The import started, or gone on with (`Imports::start()`). The store can be down: that throws. */
final readonly class SaveImport
{
    public function __construct(private Imports $imports, private ClockInterface $clock)
    {
    }

    public function __invoke(FoundTakeout $takeout): Import
    {
        return $this->imports->start(
            $takeout->directory,
            $takeout->parts,
            $takeout->deletesTakeout,
            $this->clock->now(),
        );
    }
}

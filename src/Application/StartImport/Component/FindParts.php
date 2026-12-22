<?php

declare(strict_types=1);

namespace App\Application\StartImport\Component;

use App\Application\StartImport\Data\FoundTakeout;
use App\Application\StartImport\Data\TakeoutToImport;
use App\Domain\NoSuchDirectory;
use App\Domain\Takeouts;

/** The parts in the directory. The hub's files can be out of reach: that throws. */
final readonly class FindParts
{
    public function __construct(private Takeouts $takeouts)
    {
    }

    public function __invoke(TakeoutToImport $command): FoundTakeout|NoSuchDirectory
    {
        $directory = trim($command->directory, '/');
        $parts = $this->takeouts->parts($directory);

        return $parts instanceof NoSuchDirectory
            ? $parts
            : new FoundTakeout($directory, $parts, $command->deletesTakeout);
    }
}

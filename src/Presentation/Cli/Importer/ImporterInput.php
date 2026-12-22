<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Importer;

use Symfony\Component\Console\Attribute\Option;

/** `imports:run [--once] [--pause=10]`. */
final readonly class ImporterInput
{
    /** @param int<0, 3600> $pause */
    public function __construct(
        #[Option('One step, then stop (for tests and by hand)')]
        public bool $once = false,
        #[Option('Seconds between looks for an import when none waits')]
        public int $pause = 10,
    ) {
    }
}

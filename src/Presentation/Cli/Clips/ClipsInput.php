<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Clips;

use Symfony\Component\Console\Attribute\Option;

/** `clips:run [--once] [--pause=5]`. */
final readonly class ClipsInput
{
    /** @param int<0, 3600> $pause */
    public function __construct(
        #[Option('One clip, then stop (for tests and by hand)')]
        public bool $once = false,
        #[Option('Seconds between looks for a clip when none waits')]
        public int $pause = 5,
    ) {
    }
}

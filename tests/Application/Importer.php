<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ContinueImport\ContinueImport;
use App\Application\ContinueImport\Data\NextStep;
use App\Application\ContinueImport\Data\Progress;
use App\Application\ContinueImport\Data\Step;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The importer as a scenario needs it: steps done until no import waits. */
final readonly class Importer
{
    public function __construct(private Pipelines $pipelines)
    {
    }

    public static function directory(string $name): string
    {
        return "photos/imports/$name";
    }

    public function run(): void
    {
        do {
            $progress = $this->step();
            Assert::isInstanceOf($progress, Progress::class);
        } while ($progress->step !== Step::Nothing);
    }

    public function step(): Progress|BrokenPipe
    {
        return $this->pipelines->run(ContinueImport::class, new NextStep());
    }
}

<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Importer;

use App\Application\ContinueImport\ContinueImport;
use App\Application\ContinueImport\Data\NextStep;
use App\Application\ContinueImport\Data\Progress;
use App\Application\ContinueImport\Data\Step;
use App\Presentation\Cli\Worker\FailedRounds;
use Generator;
use OpenTelemetry\Context\Context;
use Psr\Log\LoggerInterface;
use Turnout\Console\Outcome;
use Turnout\Console\Tone;
use Turnout\Pipeline\Ask;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Effects;
use Turnout\Pipeline\Stop;
use Turnout\Pipelines;

/**
 * The importer's steps (`ContinueImport`), until asked to stop. A step that broke (the database or
 * the hub's files out of reach) is done again after a wait that gets longer each time; after
 * `FailedRounds::LIMIT` in a row the importer ends with a failure, so its container starts again with
 * new connections.
 */
final readonly class RunImports
{
    /** seconds to wait after a broken step, times how many broke in a row */
    private const int WAIT = 60;

    public function __construct(private Pipelines $pipelines, private LoggerInterface $logger)
    {
    }

    /** @return Generator<int, StepDone, mixed, Outcome> */
    #[Effects]
    public function __invoke(ImporterInput $input): Generator
    {
        $failed = new FailedRounds();
        for ($number = 1;; ++$number) {
            $step = $this->step();
            if ($step === null && ($failed->oneMore() || $input->once)) {
                return Outcome::failure("{$failed->inARow()} steps broke in a row: stopping");
            }
            if ($step !== null) {
                $failed->none();
            }
            if ($input->once || (yield from Ask::for(new StepDone($number))) instanceof Stop) {
                return Outcome::text()->with(Tone::Note, "Stopped after $number steps");
            }
            if ($step === null) {
                sleep(self::WAIT * $failed->inARow());
            } elseif ($step === Step::Nothing) {
                sleep($input->pause);
            }
        }
    }

    /** A step on the root context: it starts a trace of its own, as the worker's rounds do. */
    private function step(): ?Step
    {
        $scope = Context::getRoot()->activate();
        try {
            $progress = $this->pipelines->run(ContinueImport::class, new NextStep());
        } finally {
            $scope->detach();
        }
        if ($progress instanceof BrokenPipe) {
            $this->logger->error('An import step broke: {message}', [
                'message' => $progress->exception->getMessage(),
                'exception' => $progress->exception,
            ]);

            return null;
        }
        $this->tell($progress);

        return $progress->step;
    }

    private function tell(Progress $progress): void
    {
        match ($progress->step) {
            Step::Nothing => null,
            Step::PartRead => $this->logger->info('Part of a Takeout read: {part}', ['part' => $progress->on]),
            Step::PartFailed => $this->logger->error('Part of a Takeout not readable: {part}', [
                'part' => $progress->on,
            ]),
            Step::Finished => $this->logger->info('Takeout imported: {directory}', ['directory' => $progress->on]),
        };
    }
}

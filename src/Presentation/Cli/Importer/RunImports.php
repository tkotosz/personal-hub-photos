<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Importer;

use App\Application\ContinueImport\ContinueImport;
use App\Application\ContinueImport\Data\NextStep;
use App\Application\ContinueImport\Data\Progress;
use App\Application\ContinueImport\Data\Step;
use App\Application\MakeLargePicture\Data\NextPicture;
use App\Application\MakeLargePicture\Data\PictureProgress;
use App\Application\MakeLargePicture\Data\PictureStep;
use App\Application\MakeLargePicture\MakeLargePicture;
use App\Presentation\Cli\Worker\FailedRounds;
use Closure;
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
 * The importer's steps, until asked to stop: the large pictures that are wanted (`MakeLargePicture`,
 * seconds each), and when none waits a step of an import (`ContinueImport`, minutes), so a picture never
 * waits for more than one part. One that broke holds up no import. A step that broke (the database or the
 * hub's files out of reach) is done again after a wait that gets longer each time; after
 * `FailedRounds::LIMIT` in a row the importer ends with a failure, so its container starts again with new
 * connections.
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
            $isDone = $this->step();
            if ($isDone === null && ($failed->oneMore() || $input->once)) {
                return Outcome::failure("{$failed->inARow()} steps broke in a row: stopping");
            }
            if ($isDone !== null) {
                $failed->none();
            }
            if ($input->once || (yield from Ask::for(new StepDone($number))) instanceof Stop) {
                return Outcome::text()->with(Tone::Note, "Stopped after $number steps");
            }
            if ($isDone === null) {
                sleep(self::WAIT * $failed->inARow());
            } elseif (!$isDone) {
                sleep($input->pause);
            }
        }
    }

    /** @return bool|null whether something was done; null when a step broke */
    private function step(): ?bool
    {
        $picture = $this->onItsOwn(fn (): PictureProgress|BrokenPipe => $this->pipelines->run(
            MakeLargePicture::class,
            new NextPicture(),
        ));
        if ($picture instanceof BrokenPipe) {
            $this->tellBroken('A large picture', $picture);
        } elseif ($picture->step !== PictureStep::Nothing) {
            $this->tellPicture($picture);

            return true;
        }
        $progress = $this->onItsOwn(fn (): Progress|BrokenPipe => $this->pipelines->run(
            ContinueImport::class,
            new NextStep(),
        ));
        if ($progress instanceof BrokenPipe) {
            $this->tellBroken('An import step', $progress);

            return null;
        }
        $this->tell($progress);

        return $picture instanceof BrokenPipe ? null : $progress->step !== Step::Nothing;
    }

    /**
     * A step on the root context: it starts a trace of its own, as the worker's rounds do.
     *
     * @template T
     * @param Closure(): T $step
     * @return T
     */
    private function onItsOwn(Closure $step): mixed
    {
        $scope = Context::getRoot()->activate();
        try {
            return $step();
        } finally {
            $scope->detach();
        }
    }

    private function tellBroken(string $what, BrokenPipe $broken): void
    {
        $this->logger->error("$what broke: {message}", [
            'message' => $broken->exception->getMessage(),
            'exception' => $broken->exception,
        ]);
    }

    private function tellPicture(PictureProgress $progress): void
    {
        $progress->step === PictureStep::Made
            ? $this->logger->info('Large picture made: {photo}', ['photo' => $progress->photoId])
            : $this->logger->warning('No large picture of {photo}: {why}', [
                'photo' => $progress->photoId,
                'why' => $progress->why,
            ]);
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

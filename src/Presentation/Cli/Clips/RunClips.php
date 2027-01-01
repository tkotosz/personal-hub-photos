<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Clips;

use App\Application\MakeClip\Data\ClipProgress;
use App\Application\MakeClip\Data\ClipStep;
use App\Application\MakeClip\Data\NextClip;
use App\Application\MakeClip\MakeClip;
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
 * One clip after another, until asked to stop. One that broke (the database or the hub's files out of reach) is
 * waited after, longer each time; after `FailedRounds::LIMIT` in a row it ends with a failure,
 * so its container starts again with new connections.
 */
final readonly class RunClips
{
    /** seconds to wait after a broken round, times how many broke in a row */
    private const int WAIT = 60;

    public function __construct(private Pipelines $pipelines, private LoggerInterface $logger)
    {
    }

    /** @return Generator<int, ClipRound, mixed, Outcome> */
    #[Effects]
    public function __invoke(ClipsInput $input): Generator
    {
        $failed = new FailedRounds();
        for ($number = 1;; ++$number) {
            $progress = $this->round();
            $isBroken = $progress instanceof BrokenPipe;
            if ($isBroken && ($failed->oneMore() || $input->once)) {
                return Outcome::failure("{$failed->inARow()} rounds broke in a row: stopping");
            }
            if (!$isBroken) {
                $failed->none();
            }
            if ($input->once || (yield from Ask::for(new ClipRound($number))) instanceof Stop) {
                return Outcome::text()->with(Tone::Note, "Stopped after $number rounds");
            }
            if ($isBroken) {
                sleep(self::WAIT * $failed->inARow());
            } elseif ($progress->step === ClipStep::Nothing) {
                sleep($input->pause);
            }
        }
    }

    /** A round on the root context: it starts a trace of its own, as the worker's rounds do. */
    private function round(): ClipProgress|BrokenPipe
    {
        $began = time();
        $scope = Context::getRoot()->activate();
        try {
            $progress = $this->pipelines->run(MakeClip::class, new NextClip());
        } finally {
            $scope->detach();
        }
        match (true) {
            $progress instanceof BrokenPipe => $this->logger->error('A clip broke: {message}', [
                'message' => $progress->exception->getMessage(),
                'exception' => $progress->exception,
            ]),
            $progress->step === ClipStep::Nothing => null,
            $progress->step === ClipStep::Made => $this->logger->info('Clip made in {seconds} s: {photo}', [
                'seconds' => time() - $began,
                'photo' => $progress->photoId,
            ]),
            $progress->step === ClipStep::NoRoom => $this->logger->warning('The clip of {photo} waits: {why}', [
                'photo' => $progress->photoId,
                'why' => $progress->why,
            ]),
            $progress->step === ClipStep::Failed => $this->logger->warning('No clip of {photo}: {why}', [
                'photo' => $progress->photoId,
                'why' => $progress->why,
            ]),
        };

        return $progress;
    }
}

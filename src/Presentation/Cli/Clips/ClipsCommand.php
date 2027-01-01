<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Clips;

use Turnout\Console\AnswersQuestions;
use Turnout\Console\Command;
use Turnout\Console\Outcome;
use Turnout\Console\SomethingBroke;
use Turnout\Console\Terminal;
use Turnout\Pipeline\Answer;
use Turnout\Pipeline\Pipeline;

/**
 * `clips:run`: what the `-clips` container runs: the clips asked for, one after the other, until stopped (Ctrl+C,
 * or SIGTERM). It is beside the importer, not in it: a clip can take an hour, in which no import would go on and
 * no large picture would be made. One that is stopped in the middle is made from its start the next time.
 *
 * @implements AnswersQuestions<ClipsInput>
 */
#[Command('clips:run', 'Makes the clips of videos asked for, until stopped')]
final readonly class ClipsCommand implements AnswersQuestions
{
    /** @return Pipeline<ClipsInput, Outcome, never> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ClipsInput::class, 'Clips command')
            ->pipe(RunClips::class)
            ->pipeError(SomethingBroke::class);
    }

    public function answers(Terminal $terminal, object $input): array
    {
        return [Answer::to(ClipRound::class, static fn (ClipRound $round): null => null)];
    }
}

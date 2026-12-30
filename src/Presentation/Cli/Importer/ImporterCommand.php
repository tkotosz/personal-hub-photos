<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Importer;

use Turnout\Console\AnswersQuestions;
use Turnout\Console\Command;
use Turnout\Console\Outcome;
use Turnout\Console\SomethingBroke;
use Turnout\Console\Terminal;
use Turnout\Pipeline\Answer;
use Turnout\Pipeline\Pipeline;

/**
 * `imports:run`: what the `-importer` container runs: the imports asked for, part after part, and the large
 * pictures asked for, between two parts; until stopped (Ctrl+C, or SIGTERM). It is beside the worker, not in
 * it: a part takes minutes, in which no event would be sent.
 *
 * @implements AnswersQuestions<ImporterInput>
 */
#[Command('imports:run', 'Reads the Takeouts and makes the large pictures asked for, until stopped')]
final readonly class ImporterCommand implements AnswersQuestions
{
    /** @return Pipeline<ImporterInput, Outcome, never> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ImporterInput::class, 'Importer command')
            ->pipe(RunImports::class)
            ->pipeError(SomethingBroke::class);
    }

    public function answers(Terminal $terminal, object $input): array
    {
        return [Answer::to(StepDone::class, static fn (StepDone $step): null => null)];
    }
}

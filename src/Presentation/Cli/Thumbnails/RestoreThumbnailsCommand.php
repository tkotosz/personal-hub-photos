<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Thumbnails;

use App\Application\RestoreThumbnails\Data\MissingThumbnails;
use App\Application\RestoreThumbnails\Data\Restored;
use App\Application\RestoreThumbnails\RestoreThumbnails;
use Turnout\Console\Command;
use Turnout\Console\NoInput;
use Turnout\Console\Outcome;
use Turnout\Console\SomethingBroke;
use Turnout\Pipeline\Pipeline;

/** `thumbnails:restore`: for a server whose volume was lost: the thumbnails brought back from the hub's files. */
#[Command('thumbnails:restore', "Brings the missing thumbnails back from their packs in the hub's files")]
final readonly class RestoreThumbnailsCommand
{
    /** @return Pipeline<NoInput, Outcome, never> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NoInput::class, 'Restore thumbnails command')
            ->pipe(static fn (NoInput $input): MissingThumbnails => new MissingThumbnails())
            ->pipe(RestoreThumbnails::class)
            ->pipe(static fn (Restored $restored): Outcome => Outcome::text(
                "$restored->count thumbnails were missing and are back",
            ))
            ->pipeError(SomethingBroke::class);
    }
}

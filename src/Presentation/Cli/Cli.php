<?php

declare(strict_types=1);

namespace App\Presentation\Cli;

use App\Presentation\Cli\Clips\ClipsCommand;
use App\Presentation\Cli\Importer\ImporterCommand;
use App\Presentation\Cli\Migrate\MigrateCommand;
use App\Presentation\Cli\Thumbnails\RestoreThumbnailsCommand;
use App\Presentation\Cli\Worker\WorkerCommand;
use Turnout\Console\Commands;

/**
 * The console commands `vendor/bin/turnout` lists beside its own: the `-migrate`, `-worker`,
 * `-importer` and `-clips` containers run one each; `thumbnails:restore` is run by hand.
 */
final readonly class Cli implements Commands
{
    public function commands(): array
    {
        return [
            MigrateCommand::class,
            WorkerCommand::class,
            ImporterCommand::class,
            ClipsCommand::class,
            RestoreThumbnailsCommand::class,
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Application\ContinueImport\Component;

use App\Application\ContinueImport\Data\Progress;
use App\Application\ContinueImport\Data\Step;
use App\Domain\Import;
use App\Domain\Imports;
use App\Domain\Photos;
use App\Domain\Pictures;
use App\Domain\TakeoutPart;
use App\Domain\Takeouts;
use App\Domain\Thumbnails;
use Psr\Clock\ClockInterface;

/** One part: its files kept (`KeepFiles`), its thumbnails backed up as one pack, the part marked as read. */
final readonly class ReadPart
{
    public function __construct(
        private Takeouts $takeouts,
        private Imports $imports,
        private Photos $photos,
        private Pictures $pictures,
        private Thumbnails $thumbnails,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(Import $import, TakeoutPart $part): Progress
    {
        $keep = new KeepFiles(
            $import->id,
            $this->imports,
            $this->photos,
            $this->pictures,
            $this->thumbnails,
            $this->clock->now(),
        );
        $unreadable = $this->takeouts->read($part, $keep);
        if ($unreadable !== null) {
            $this->imports->partFailed($import->id, $part, $unreadable->why);

            return new Progress(Step::PartFailed, $part->name());
        }
        if ($keep->thumbnails() !== []) {
            $this->thumbnails->backUp($keep->thumbnails(), "$import->id/{$part->name()}");
        }
        $this->imports->partRead($import->id, $part, $this->clock->now());

        return new Progress(Step::PartRead, $part->name());
    }
}

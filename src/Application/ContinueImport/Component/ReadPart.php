<?php

declare(strict_types=1);

namespace App\Application\ContinueImport\Component;

use App\Application\ContinueImport\Data\Progress;
use App\Application\ContinueImport\Data\Step;
use App\Domain\Import;
use App\Domain\Imports;
use App\Domain\OriginalFiles;
use App\Domain\Originals;
use App\Domain\Photos;
use App\Domain\Pictures;
use App\Domain\RefusedFile;
use App\Domain\TakeoutPart;
use App\Domain\Takeouts;
use App\Domain\Thumbnails;
use Psr\Clock\ClockInterface;

/**
 * One part: its files kept (`KeepFiles`), its thumbnails backed up as one pack, the part marked as read.
 * A part with a file the hub's files did not take has failed, so its Takeout is not deleted.
 */
final readonly class ReadPart
{
    public function __construct(
        private Takeouts $takeouts,
        private Imports $imports,
        private Photos $photos,
        private Pictures $pictures,
        private Thumbnails $thumbnails,
        private Originals $originals,
        private OriginalFiles $originalFiles,
        private PhotoOfFile $photoOfFile,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(Import $import, TakeoutPart $part): Progress
    {
        $keepOriginals = new KeepOriginals($import->id, $this->originals, $this->originalFiles, $this->photos);
        $keep = new KeepFiles(
            $import->id,
            $this->imports,
            $this->photos,
            $this->pictures,
            $this->thumbnails,
            $this->originals,
            $keepOriginals,
            $this->photoOfFile,
            $this->clock->now(),
        );
        $unreadable = $this->takeouts->read($part, $keep);
        $refused = $keepOriginals->finish();
        if ($unreadable !== null) {
            $this->imports->partFailed($import->id, $part, $unreadable->why);

            return new Progress(Step::PartFailed, $part->name());
        }
        if ($keep->thumbnails() !== []) {
            $this->thumbnails->backUp($keep->thumbnails(), "$import->id/{$part->name()}");
        }
        if ($refused !== []) {
            $this->imports->partFailed($import->id, $part, self::why($refused));

            return new Progress(Step::PartFailed, $part->name());
        }
        $this->imports->partRead($import->id, $part, $this->clock->now());

        return new Progress(Step::PartRead, $part->name());
    }

    /** @param non-empty-list<RefusedFile> $refused */
    private static function why(array $refused): string
    {
        $first = basename($refused[0]->path) . " ({$refused[0]->why})";
        $others = count($refused) - 1;

        return "the hub's files did not take $first" . ($others === 0 ? '' : ", and $others more");
    }
}

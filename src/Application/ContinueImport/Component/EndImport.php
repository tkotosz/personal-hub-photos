<?php

declare(strict_types=1);

namespace App\Application\ContinueImport\Component;

use App\Application\ContinueImport\Data\Progress;
use App\Application\ContinueImport\Data\Step;
use App\Domain\Import;
use App\Domain\ImportReport;
use App\Domain\Imports;
use App\Domain\Photos;
use App\Domain\TakeoutNames;
use App\Domain\Takeouts;
use App\Domain\WaitingFile;
use Psr\Clock\ClockInterface;

/**
 * The end of an import, once every part was tried. A file still waiting has no metadata of its own
 * (`TakeoutNames`):
 *
 * - a video too large for a ZIP file came without its folder: it belongs to the only photo of its name;
 * - an edited copy is what Google Photos shows, so its picture takes the place of its original's;
 * - a motion photo's clip belongs to its photo, whose picture stays;
 * - anything else is reported.
 *
 * The Takeout is deleted when that was asked for, every part was read, and there was a
 * photo in it: one without any is an export of something else, which is nobody's to delete here.
 */
final readonly class EndImport
{
    public function __construct(
        private Imports $imports,
        private Photos $photos,
        private Takeouts $takeouts,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(Import $import): Progress
    {
        $edited = 0;
        $clips = 0;
        $leftOver = [];
        foreach ($this->originalsFirst($import->id) as $file) {
            if ($file->isLoose()) {
                $photo = $this->photoOfLoose($import->id, $file);
                if ($photo !== null) {
                    $this->photos->keepPicture($photo, $file->picture);
                    continue;
                }
            } elseif (($described = $this->photoOf($import->id, $file->folder, $file->name)) !== null) {
                $this->photos->keepPicture($described, $file->picture);
                continue;
            } elseif (($original = $this->originalOf($import->id, $file)) !== null) {
                // one nothing could be made a thumbnail of would only take the original's away
                if ($file->picture->thumbnail !== null) {
                    $this->photos->keepPicture($original, $file->picture);
                }
                ++$edited;
                continue;
            } elseif ($this->photoOfClip($import->id, $file) !== null) {
                ++$clips;
                continue;
            }
            $leftOver[] = $file->isLoose() ? $file->name : "$file->folder/$file->name";
        }
        // the import as it is after its last part: the one given may be older than its failed parts
        $finished = $this->imports->finish(
            $import->id,
            new ImportReport($edited, $clips, $leftOver),
            $this->clock->now(),
        );
        if ($finished->deletesTakeout && $finished->failedParts === [] && $finished->photos > 0) {
            $this->takeouts->delete($finished->directory);
        }

        return new Progress(Step::Finished, $finished->directory);
    }

    private function photoOfLoose(string $importId, WaitingFile $file): ?string
    {
        $title = TakeoutNames::beforePartNumber($file->name);

        return $title === null ? null : $this->imports->photoTitled($importId, $title);
    }

    private function originalOf(string $importId, WaitingFile $file): ?string
    {
        $original = TakeoutNames::originalOf($file->name);

        return $original === null
            ? null
            : $this->photoOf($importId, $file->folder, $original);
    }

    /** The photo of a file, under any of the names its metadata can have. */
    private function photoOf(string $importId, string $folder, string $name): ?string
    {
        foreach (TakeoutNames::metadataNamesOf($name) as $metadata) {
            $photo = $this->imports->photoDescribedBy($importId, $folder, $metadata);
            if ($photo !== null) {
                return $photo;
            }
        }

        return null;
    }

    /** @return list<WaitingFile> the edited copies last: their picture takes the place of the original's */
    private function originalsFirst(string $importId): array
    {
        $isEdited = static fn (WaitingFile $file): bool => TakeoutNames::originalOf($file->name) !== null;
        $files = $this->imports->waiting($importId);

        return [
            ...array_filter($files, static fn (WaitingFile $file): bool => !$isEdited($file)),
            ...array_filter($files, $isEdited),
        ];
    }

    private function photoOfClip(string $importId, WaitingFile $file): ?string
    {
        $start = TakeoutNames::photoOfClip($file->name);

        return $start === null ? null : $this->imports->photoDescribedByStart($importId, $file->folder, $start);
    }
}

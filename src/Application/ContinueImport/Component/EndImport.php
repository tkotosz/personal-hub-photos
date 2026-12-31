<?php

declare(strict_types=1);

namespace App\Application\ContinueImport\Component;

use App\Application\ContinueImport\Data\Progress;
use App\Application\ContinueImport\Data\Step;
use App\Domain\Import;
use App\Domain\ImportReport;
use App\Domain\Imports;
use App\Domain\OriginalFiles;
use App\Domain\OriginalRole;
use App\Domain\Originals;
use App\Domain\Photos;
use App\Domain\SamePhotos;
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
 * Its file, stored when its part was read, is moved to where it belongs. Then a new photo that is one known before,
 * under another link, is joined to it (`SamePhotos`).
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
        private Originals $originals,
        private OriginalFiles $originalFiles,
        private PhotoOfFile $photoOfFile,
        private SamePhotos $samePhotos,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(Import $import): Progress
    {
        $keep = new KeepOriginals($import->id, $this->originals, $this->originalFiles, $this->photos);
        $edited = 0;
        $clips = 0;
        $leftOver = [];
        foreach ($this->originalsFirst($import->id) as $file) {
            $of = $this->photoOfFile->find($import->id, $file->folder, $file->name);
            if ($of === null) {
                $leftOver[] = $file->isLoose() ? $file->name : "$file->folder/$file->name";
                $keep->belongsToNone($file->sha256, $file->name, $import->directory);
                continue;
            }
            // an edited copy nothing could be made a thumbnail of would only take the original's away
            if (
                $of->role === OriginalRole::Own
                || ($of->role === OriginalRole::Edited && $file->picture->thumbnail !== null)
            ) {
                $this->photos->keepPicture($of->photoId, $file->picture);
            }
            $edited += (int) ($of->role === OriginalRole::Edited);
            $clips += (int) ($of->role === OriginalRole::Clip);
            $keep->belongs($file->sha256, TakeoutNames::withoutPartNumber($file->folder, $file->name), $of);
        }
        // every file is stored already, or its part has failed: these are the ones moved now
        $keep->finish();
        // only now is it known which file each photo has
        $this->samePhotos->join($import->id, $this->clock->now());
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
}

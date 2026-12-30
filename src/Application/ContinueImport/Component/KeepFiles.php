<?php

declare(strict_types=1);

namespace App\Application\ContinueImport\Component;

use App\Domain\GoogleMetadata;
use App\Domain\Imports;
use App\Domain\NotAPhoto;
use App\Domain\OriginalRole;
use App\Domain\Originals;
use App\Domain\PhotoFile;
use App\Domain\Photos;
use App\Domain\Picture;
use App\Domain\Pictures;
use App\Domain\TakeoutFile;
use App\Domain\TakeoutNames;
use App\Domain\TakeoutReader;
use App\Domain\Thumbnails;
use App\Domain\WaitingFile;
use DateTimeImmutable;

/**
 * The files of a part as they come: a metadata file is a photo kept; a photo's or video's file is kept
 * as it is (`KeepOriginals`), and gives the photo it belongs to its size and thumbnail. The two can be
 * in different parts, in either order, so a file whose metadata has not come yet waits for it.
 */
final class KeepFiles implements TakeoutReader
{
    /** @var array<string, true> the thumbnails of the photos in this part */
    private array $thumbnailIds = [];

    public function __construct(
        private readonly string $importId,
        private readonly Imports $imports,
        private readonly Photos $photos,
        private readonly Pictures $pictures,
        private readonly Thumbnails $thumbnails,
        private readonly Originals $originals,
        private readonly KeepOriginals $keepOriginals,
        private readonly PhotoOfFile $photoOfFile,
        private readonly DateTimeImmutable $at,
    ) {
    }

    /** What is in Google's trash is left out; so is a JSON file that describes no photo. */
    public function json(string $folder, string $name, string $text): void
    {
        $metadata = GoogleMetadata::from($text);
        if ($metadata instanceof NotAPhoto || $metadata->isTrashed) {
            return;
        }
        $photoId = $this->photos->keep($metadata, $this->importId, $this->at);
        $this->imports->describes($this->importId, $folder, $name, $metadata->fileName, $photoId);
        $waiting = $this->imports->takeWaitingFor($this->importId, $folder, $name);
        if ($waiting !== null) {
            $this->photos->keepPicture($photoId, $waiting->picture);
            $this->keepOriginals->belongs(
                $waiting->sha256,
                $waiting->name,
                new PhotoFile($photoId, OriginalRole::Own),
            );
        }
    }

    public function media(TakeoutFile $file): void
    {
        // the photo's own name first; a name without its ending only at the import's end (`EndImport`)
        $names = TakeoutNames::metadataNamesOf($file->name);
        $photoId = $this->imports->photoDescribedBy($this->importId, $file->folder, $names[0])
            ?? $this->imports->photoDescribedBy($this->importId, $file->folder, TakeoutNames::metadataOf($file->name));
        $own = $photoId === null ? null : new PhotoFile($photoId, OriginalRole::Own);
        $this->keepOriginals->store(
            $file->sha256,
            $file->bytes,
            TakeoutNames::withoutPartNumber($file->folder, $file->name),
            $file->path,
            $own ?? $this->photoOfFile->find($this->importId, $file->folder, $file->name),
        );
        if ($own === null) {
            $this->imports->wait(
                $this->importId,
                new WaitingFile($file->folder, $file->name, $this->read($file), $file->sha256),
            );

            return;
        }
        if (!$this->isPictureKnown($own->photoId)) {
            $this->photos->keepPicture($own->photoId, $this->read($file));
        }
        $this->keepOriginals->belongs($file->sha256, $file->name, $own);
    }

    /** @return list<string> */
    public function thumbnails(): array
    {
        return array_map(strval(...), array_keys($this->thumbnailIds));
    }

    /**
     * Whether a photo's own file has nothing to add: its thumbnail is there, and is not that of an edited
     * copy, which this import may no longer have.
     */
    private function isPictureKnown(string $photoId): bool
    {
        $thumbnail = $this->photos->get($photoId)?->picture->thumbnail;
        if (
            $thumbnail === null
            || $this->originals->shownOf($photoId) === OriginalRole::Edited
            || $this->thumbnails->get($thumbnail) === null
        ) {
            return false;
        }
        $this->thumbnailIds[$thumbnail] = true;

        return true;
    }

    private function read(TakeoutFile $file): Picture
    {
        $read = $this->pictures->read($file->path);
        if ($read->thumbnail === null) {
            return $read->picture;
        }
        $id = $this->thumbnails->keep($read->thumbnail);
        $this->thumbnailIds[$id] = true;

        return $read->picture->withThumbnail($id);
    }
}

<?php

declare(strict_types=1);

namespace App\Application\ContinueImport\Component;

use App\Domain\GoogleMetadata;
use App\Domain\Imports;
use App\Domain\NotAPhoto;
use App\Domain\Photos;
use App\Domain\Pictures;
use App\Domain\TakeoutNames;
use App\Domain\TakeoutReader;
use App\Domain\Thumbnails;
use App\Domain\WaitingFile;
use DateTimeImmutable;

/**
 * The files of a part as they come: a metadata file is a photo kept; a photo's or video's file gives
 * the photo it belongs to its size and thumbnail. The two can be in different parts, in either order,
 * so a file whose metadata has not come yet waits for it.
 */
final class KeepFiles implements TakeoutReader
{
    /** @var array<string, true> the thumbnails made from this part's files */
    private array $made = [];

    public function __construct(
        private readonly string $importId,
        private readonly Imports $imports,
        private readonly Photos $photos,
        private readonly Pictures $pictures,
        private readonly Thumbnails $thumbnails,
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
        }
    }

    public function media(string $folder, string $name, string $path): void
    {
        $read = $this->pictures->read($path);
        $picture = $read->picture;
        if ($read->thumbnail !== null) {
            $id = $this->thumbnails->keep($read->thumbnail);
            $this->made[$id] = true;
            $picture = $picture->withThumbnail($id);
        }
        // the photo's own name first; a name without its ending only at the import's end (`EndImport`)
        $photoId = $this->imports->photoDescribedBy($this->importId, $folder, TakeoutNames::metadataNamesOf($name)[0])
            ?? $this->imports->photoDescribedBy($this->importId, $folder, TakeoutNames::metadataOf($name));
        if ($photoId === null) {
            $this->imports->wait($this->importId, new WaitingFile($folder, $name, $picture));
        } else {
            $this->photos->keepPicture($photoId, $picture);
        }
    }

    /** @return list<string> */
    public function thumbnails(): array
    {
        return array_map(strval(...), array_keys($this->made));
    }
}

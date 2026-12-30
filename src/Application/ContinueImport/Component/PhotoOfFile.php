<?php

declare(strict_types=1);

namespace App\Application\ContinueImport\Component;

use App\Domain\Imports;
use App\Domain\OriginalRole;
use App\Domain\PhotoFile;
use App\Domain\TakeoutNames;

/**
 * The photo a file of an import belongs to, by the names of the metadata read so far, under all the
 * rules of `TakeoutNames`. It is certain only once every part was read: before that, a better match can
 * still come.
 */
final readonly class PhotoOfFile
{
    public function __construct(private Imports $imports)
    {
    }

    public function find(string $importId, string $folder, string $name): ?PhotoFile
    {
        if ($folder === '') {
            return self::file($this->photoOfLoose($importId, $name), OriginalRole::Own);
        }

        return self::file($this->photoOf($importId, $folder, $name), OriginalRole::Own)
            ?? self::file($this->photoOfEdited($importId, $folder, $name), OriginalRole::Edited)
            ?? self::file($this->photoOfClip($importId, $folder, $name), OriginalRole::Clip);
    }

    private static function file(?string $photoId, OriginalRole $role): ?PhotoFile
    {
        return $photoId === null ? null : new PhotoFile($photoId, $role);
    }

    /** A video too large for a ZIP file came without its folder: it belongs to the only photo of its name. */
    private function photoOfLoose(string $importId, string $name): ?string
    {
        $title = TakeoutNames::beforePartNumber($name);

        return $title === null ? null : $this->imports->photoTitled($importId, $title);
    }

    private function photoOfEdited(string $importId, string $folder, string $name): ?string
    {
        $original = TakeoutNames::originalOf($name);

        return $original === null ? null : $this->photoOf($importId, $folder, $original);
    }

    private function photoOfClip(string $importId, string $folder, string $name): ?string
    {
        $start = TakeoutNames::photoOfClip($name);

        return $start === null ? null : $this->imports->photoDescribedByStart($importId, $folder, $start);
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
}

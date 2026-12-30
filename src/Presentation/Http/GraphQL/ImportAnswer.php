<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Domain\Import;

/** An import as the schema's `PhotoImport`. */
final readonly class ImportAnswer
{
    /** @return array<string, mixed> */
    public static function of(Import $import): array
    {
        $failed = [];
        foreach ($import->failedParts as $path => $problem) {
            $failed[] = ['path' => $path, 'problem' => $problem];
        }

        return [
            'id' => $import->id,
            'directory' => $import->directory,
            'deletesTakeout' => $import->deletesTakeout,
            'requestedAt' => PhotoAnswer::time($import->requestedAt),
            'finishedAt' => $import->finishedAt === null ? null : PhotoAnswer::time($import->finishedAt),
            'parts' => $import->parts,
            'partsRead' => $import->partsRead,
            'failedParts' => $failed,
            'newPhotos' => $import->newPhotos,
            'photos' => $import->photos,
            'withoutThumbnail' => $import->withoutThumbnail,
            'newOriginals' => $import->newOriginals,
            'originals' => $import->originals,
            'editedCopies' => $import->report?->editedCopies,
            'clips' => $import->report?->clips,
            'leftOver' => $import->report?->leftOver,
        ];
    }
}

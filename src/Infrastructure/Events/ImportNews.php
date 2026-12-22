<?php

declare(strict_types=1);

namespace App\Infrastructure\Events;

use App\Domain\Import;
use DateTimeImmutable;

/**
 * An import's end as the owner is told it (`photos.notification.requested`, personal-hub
 * contract/notifications.md): counts only, nothing about a photo.
 */
final readonly class ImportNews
{
    /** @return array<string, string> */
    public static function of(Import $import, DateTimeImmutable $at): array
    {
        $failed = count($import->failedParts);
        $text = sprintf('%s new, %s in all.', number_format($import->newPhotos), number_format($import->photos));

        return [
            // an import can end twice: once with failed parts, and once more after they were read again
            'dedupeKey' => "import-finished:$import->id:{$at->format('U')}",
            'title' => $failed === 0 ? 'Photos imported' : 'Photos imported, with failed parts',
            'text' => $failed === 0
                ? $text
                : sprintf('%s %d of %d parts could not be read.', $text, $failed, $import->parts),
            'link' => '/photos',
            'urgency' => $failed === 0 ? 'low' : 'normal',
        ];
    }
}

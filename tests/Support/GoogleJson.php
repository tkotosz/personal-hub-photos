<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\GoogleMetadata;
use App\Domain\Position;
use LogicException;

use function Safe\json_encode;
use function Safe\strtotime;

/** The JSON file Google puts beside a photo in a Takeout, for an invented photo. */
final readonly class GoogleJson
{
    /** @param list<string> $people */
    public static function of(
        string $link,
        string $title,
        string $taken = '2026-07-10 10:00',
        ?Position $position = null,
        array $people = [],
        string $description = '',
        bool $isTrashed = false,
        string $added = '2026-07-14 03:33',
    ): string {
        return json_encode([
            'title' => $title,
            'description' => $description,
            'imageViews' => '3',
            'creationTime' => ['timestamp' => (string) strtotime("$added UTC"), 'formatted' => 'not read'],
            'photoTakenTime' => ['timestamp' => (string) strtotime("$taken UTC"), 'formatted' => 'not read'],
            'geoData' => [
                'latitude' => $position->latitude ?? 0.0,
                'longitude' => $position->longitude ?? 0.0,
                'altitude' => 0.0,
            ],
            'people' => array_map(static fn (string $name): array => ['name' => $name], $people),
            'url' => "https://photos.google.com/photo/$link",
        ] + ($isTrashed ? ['trashed' => true] : []));
    }

    /** @param list<string> $people */
    public static function metadata(
        string $link,
        string $title,
        string $taken = '2026-07-10 10:00',
        ?Position $position = null,
        array $people = [],
        string $description = '',
        string $added = '2026-07-14 03:33',
    ): GoogleMetadata {
        $metadata = GoogleMetadata::from(
            self::of($link, $title, $taken, $position, $people, $description, added: $added),
        );

        return $metadata instanceof GoogleMetadata ? $metadata : throw new LogicException($metadata->why);
    }
}

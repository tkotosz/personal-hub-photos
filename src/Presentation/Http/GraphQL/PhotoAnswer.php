<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Domain\Photo;
use App\Presentation\Http\Thumbnails\ThumbnailEndpoint;
use DateTimeImmutable;
use DateTimeZone;

/** A photo as the schema's `Photo`; the thumbnail itself and the clip are read only when they are asked for (`AdminSubgraph`). */
final readonly class PhotoAnswer
{
    /** where the thumbnail's id is kept for its resolver; no field of the schema */
    public const string THUMBNAIL_ID = 'thumbnailId';

    /** what its file says, for the resolvers of its clip; no field of the schema either */
    public const string PICTURE = 'picture';

    /** @return array<string, mixed> */
    public static function of(Photo $photo): array
    {
        return [
            'id' => $photo->id,
            'link' => $photo->link->asString(),
            'fileName' => $photo->fileName,
            'kind' => strtoupper($photo->picture->kind->value),
            'takenAt' => self::time($photo->takenAt),
            'position' => $photo->position === null ? null : [
                'latitude' => $photo->position->latitude,
                'longitude' => $photo->position->longitude,
            ],
            'description' => $photo->description,
            'people' => $photo->people,
            'width' => $photo->picture->width,
            'height' => $photo->picture->height,
            'durationSeconds' => $photo->picture->durationSeconds,
            'camera' => $photo->picture->camera,
            'thumbnailPath' => $photo->picture->thumbnail === null
                ? null
                : ThumbnailEndpoint::pathOf($photo->picture->thumbnail),
            self::PICTURE => $photo->picture,
            self::THUMBNAIL_ID => $photo->picture->thumbnail,
        ];
    }

    public static function time(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }
}

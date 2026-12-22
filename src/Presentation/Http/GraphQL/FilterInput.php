<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\ListPhotos\ReadModel\PhotoFilter;
use App\Domain\PhotoKind;
use App\Domain\Position;
use DateMalformedStringException;
use GraphQL\Error\UserError;
use Safe\DateTimeImmutable;

use function Safe\preg_match;

/** The schema's `PhotoFilterInput` read. What cannot be meant (a time that is none) is a GraphQL error. */
final readonly class FilterInput
{
    private const float MOST_METERS = 1000000.0;

    /** @param array<string, mixed> $args the field's arguments */
    public static function of(array $args): PhotoFilter
    {
        $filter = is_array($args['filter'] ?? null) ? $args['filter'] : [];
        $near = is_array($filter['near'] ?? null) ? $filter['near'] : null;
        $kind = $filter['kind'] ?? null;

        return new PhotoFilter(
            self::time($filter['from'] ?? null, 'from'),
            self::time($filter['to'] ?? null, 'to'),
            $near === null ? null : self::point($near),
            self::meters($near['meters'] ?? null),
            self::text($filter['person'] ?? null),
            self::text($filter['text'] ?? null),
            is_string($kind) ? PhotoKind::from(strtolower($kind)) : null,
        );
    }

    /** @param array<mixed> $near */
    private static function point(array $near): Position
    {
        $latitude = $near['latitude'] ?? null;
        $longitude = $near['longitude'] ?? null;
        $point = is_numeric($latitude) && is_numeric($longitude)
            ? Position::from((float) $latitude, (float) $longitude)
            : null;

        return $point ?? throw new UserError('near is no point on Earth');
    }

    private static function meters(mixed $meters): float
    {
        $meters = is_numeric($meters) ? (float) $meters : 1000.0;

        return $meters >= 1.0 && $meters <= self::MOST_METERS
            ? $meters
            : throw new UserError('near.meters is 1 to 1,000,000');
    }

    /** A time as ISO 8601 writes it, with the date first: `yesterday` and the like are no times here. */
    private static function time(mixed $time, string $name): ?DateTimeImmutable
    {
        if ($time === null) {
            return null;
        }
        try {
            return is_string($time) && preg_match('/^\d{4}-\d{2}-\d{2}(T[\d:.]+(Z|[+-]\d{2}:?\d{2})?)?$/', $time) === 1
                ? new DateTimeImmutable($time)
                : throw new UserError("$name is no time (2026-07-01T00:00:00Z)");
        } catch (DateMalformedStringException) {
            throw new UserError("$name is no time (2026-07-01T00:00:00Z)");
        }
    }

    private static function text(mixed $text): ?string
    {
        return is_string($text) && trim($text) !== '' ? trim($text) : null;
    }
}

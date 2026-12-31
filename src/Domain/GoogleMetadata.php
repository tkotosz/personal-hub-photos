<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use JsonException;
use Tkotosz\NoThrow\NoThrow;

/**
 * What Google says about a photo in the JSON file beside it in a Takeout: its link, the name it was
 * uploaded with, when and where it was taken, when it came into Google Photos. The file's text is kept
 * whole, for what is not read from it yet: the Takeout itself is deleted after its import.
 */
final readonly class GoogleMetadata
{
    /** @param list<string> $people the names Google recognized on it */
    #[NoThrow]
    private function __construct(
        public PhotoLink $link,
        public string $fileName,
        public DateTimeImmutable $takenAt,
        public ?DateTimeImmutable $addedAt,
        public ?Position $position,
        public ?string $description,
        public array $people,
        public bool $isTrashed,
        public string $json,
    ) {
    }

    /** The metadata a file's text holds, or why it is none. */
    #[NoThrow]
    public static function from(string $json): self|NotAPhoto
    {
        try {
            $data = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return new NotAPhoto('it is no JSON');
        }
        if (!is_array($data) || !is_string($data['url'] ?? null) || !is_string($data['title'] ?? null)) {
            return new NotAPhoto('it has no address or no title');
        }
        $link = PhotoLink::from($data['url']);
        if ($link instanceof NotAPhoto) {
            return $link;
        }
        $takenAt = self::time($data['photoTakenTime'] ?? null);
        if ($takenAt === null) {
            return new NotAPhoto('it does not say when it was taken');
        }

        return new self(
            $link,
            self::text($data['title']) ?? '',
            $takenAt,
            self::time($data['creationTime'] ?? null),
            self::position($data['geoData'] ?? null) ?? self::position($data['geoDataExif'] ?? null),
            self::text($data['description'] ?? null),
            self::people($data['people'] ?? null),
            ($data['trashed'] ?? false) === true,
            $json,
        );
    }

    #[NoThrow]
    private static function time(mixed $time): ?DateTimeImmutable
    {
        $timestamp = is_array($time) ? ($time['timestamp'] ?? null) : null;
        // PHP's own preg_match: a fixed pattern, never false (the safe one throws, which the domain does not)
        // @phpstan-ignore theCodingMachineSafe.function
        if (!is_string($timestamp) || preg_match('/^-?\d{1,11}$/', $timestamp) !== 1) {
            return null;
        }

        // @phpstan-ignore theCodingMachineSafe.class
        return new DateTimeImmutable()->setTimestamp((int) $timestamp);
    }

    #[NoThrow]
    private static function position(mixed $position): ?Position
    {
        $latitude = is_array($position) ? ($position['latitude'] ?? null) : null;
        $longitude = is_array($position) ? ($position['longitude'] ?? null) : null;

        return is_numeric($latitude) && is_numeric($longitude)
            ? Position::from((float) $latitude, (float) $longitude)
            : null;
    }

    /** @return list<string> */
    #[NoThrow]
    private static function people(mixed $people): array
    {
        $names = [];
        foreach (is_array($people) ? $people : [] as $person) {
            $name = self::text(is_array($person) ? ($person['name'] ?? null) : null);
            if ($name !== null && !in_array($name, $names, true)) {
                $names[] = $name;
            }
        }

        return $names;
    }

    /** A text without spaces around it, and without the byte 0, which no database takes; null when nothing is left. */
    #[NoThrow]
    private static function text(mixed $text): ?string
    {
        $text = is_string($text) ? trim(str_replace("\0", '', $text)) : '';

        return $text === '' ? null : $text;
    }
}

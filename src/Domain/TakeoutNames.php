<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/**
 * How the files of a Takeout are named, which is the only thing that says which belong together:
 *
 * - `beach.jpg` is described by `beach.jpg.supplemental-metadata.json`;
 * - a second file of that name in the folder is `beach(1).jpg`, described by
 *   `beach.jpg.supplemental-metadata(1).json`: the number moves;
 * - a photo whose own name ends in a number keeps it there: `beach(0).jpg` is described by
 *   `beach(0).jpg.supplemental-metadata.json`;
 * - a photo whose own name has no ending gets one, and its metadata does not: `beach.jpg` is
 *   described by `beach.supplemental-metadata.json`;
 * - `beach-edited.jpg` is the edited copy of `beach.jpg`, and has no metadata of its own; the word
 *   is in the language of the account (`-szerkesztve`, `-bearbeitet`);
 * - the clip of a motion photo has the photo's name with another ending (`beach.MP4` of `beach.HEIC`);
 * - a file larger than a part is a part of its own, with the part's number: `beach-023.mp4`.
 */
final readonly class TakeoutNames
{
    private const string METADATA = '.supplemental-metadata';

    /** The metadata file that describes a photo's or video's file, as a rule (`metadataNamesOf`: the others). */
    #[NoThrow]
    public static function metadataOf(string $file): string
    {
        // PHP's own preg_match: a fixed pattern, never false (the safe one throws, which the domain does not)
        // @phpstan-ignore theCodingMachineSafe.function
        return preg_match('/^(.+)\((\d+)\)(\.[^.]+)?$/', $file, $parts) === 1
            ? $parts[1] . ($parts[3] ?? '') . self::METADATA . "($parts[2]).json"
            : $file . self::METADATA . '.json';
    }

    /**
     * Every name the metadata of a file can have, the surest first. A number at the end of a name is
     * the photo's own when there is metadata of just that name.
     *
     * @return non-empty-list<string>
     */
    #[NoThrow]
    public static function metadataNamesOf(string $file): array
    {
        $names = [$file . self::METADATA . '.json', self::metadataOf($file)];
        $withoutEnding = pathinfo($file, PATHINFO_FILENAME);
        if ($withoutEnding !== '') {
            $names[] = $withoutEnding . self::METADATA . '.json';
            $names[] = self::metadataOf($withoutEnding);
        }

        return array_values(array_unique($names));
    }

    #[NoThrow]
    public static function isJson(string $file): bool
    {
        return str_ends_with(strtolower($file), '.json');
    }

    /** The file a copy was edited from; null when the name is not one of an edited copy. */
    #[NoThrow]
    public static function originalOf(string $file): ?string
    {
        // PHP's own preg_match: a fixed pattern, never false (the safe one throws, which the domain does not)
        // @phpstan-ignore theCodingMachineSafe.function
        return preg_match('/^(.+)-\p{L}+((?:\(\d+\))?(?:\.[^.]+)?)$/u', $file, $parts) === 1
            ? $parts[1] . $parts[2]
            : null;
    }

    /** The start of every metadata file's name a motion photo's clip can belong to: its own name up to the ending. */
    #[NoThrow]
    public static function photoOfClip(string $file): ?string
    {
        $name = pathinfo($file, PATHINFO_FILENAME);

        return $name === '' || PhotoKind::ofFile($file) !== PhotoKind::Video ? null : "$name.";
    }

    /** The name a file had before it became a part of its own (`beach-023.mp4` → `beach.mp4`); null when it has no number. */
    #[NoThrow]
    public static function beforePartNumber(string $file): ?string
    {
        // PHP's own preg_match: a fixed pattern, never false (the safe one throws, which the domain does not)
        // @phpstan-ignore theCodingMachineSafe.function
        return preg_match('/^(.+)-\d{3,}(\.[^.]+)$/', $file, $parts) === 1 ? $parts[1] . $parts[2] : null;
    }

    /** The name of a file without the number of the part it was, when it was one (a file in no folder). */
    #[NoThrow]
    public static function withoutPartNumber(string $folder, string $file): string
    {
        return $folder === '' ? self::beforePartNumber($file) ?? $file : $file;
    }
}

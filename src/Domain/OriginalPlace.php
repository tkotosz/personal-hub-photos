<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use DateTimeZone;
use Tkotosz\NoThrow\NoThrow;

/**
 * Where an original belongs in the hub's files:
 *
 * - a photo's: `photos/originals/<year>/<month>/<name>`, by when the photo was taken (UTC);
 * - one whose photo is not known yet: `photos/originals/waiting/<name>`;
 * - one that belongs to no photo: `photos/originals/unmatched/<import>/<name>`.
 */
final readonly class OriginalPlace
{
    private const string FOLDER = 'photos/originals';
    private const string WAITING = self::FOLDER . '/waiting/';
    private const string UNMATCHED = self::FOLDER . '/unmatched/';

    #[NoThrow]
    private function __construct(public string $path)
    {
    }

    #[NoThrow]
    public static function ofPhoto(DateTimeImmutable $takenAt, string $name): self
    {
        $month = $takenAt->setTimezone(new DateTimeZone('UTC'))->format('Y/m');

        return new self(self::FOLDER . "/$month/" . self::segment($name));
    }

    #[NoThrow]
    public static function waiting(string $name): self
    {
        return new self(self::WAITING . self::segment($name));
    }

    /** @param string $directory the Takeout's, in the hub's files */
    #[NoThrow]
    public static function unmatched(string $directory, string $name): self
    {
        return new self(self::UNMATCHED . self::segment(basename($directory)) . '/' . self::segment($name));
    }

    /** A place as it was kept. */
    #[NoThrow]
    public static function at(string $path): self
    {
        return new self($path);
    }

    /** The place of the same name beside this one: `beach (2).jpg` for `beach.jpg`. */
    #[NoThrow]
    public function numbered(int $number): self
    {
        $name = basename($this->path);
        $start = pathinfo($name, PATHINFO_FILENAME) ?: $name;
        $ending = substr($name, strlen($start));

        return new self(substr($this->path, 0, -strlen($name)) . "$start ($number)$ending");
    }

    /** Whether more is known of a file that belongs here: a photo's place is better than any other. */
    #[NoThrow]
    public function isBetterThan(self $other): bool
    {
        return $this->rank() > $other->rank();
    }

    #[NoThrow]
    private function rank(): int
    {
        return match (true) {
            str_starts_with($this->path, self::WAITING) => 0,
            str_starts_with($this->path, self::UNMATCHED) => 1,
            default => 2,
        };
    }

    /** A name that can stand in a path of the hub's files. */
    #[NoThrow]
    private static function segment(string $name): string
    {
        // PHP's own preg_replace: a fixed pattern, never null (the safe one throws, which the domain does not)
        // @phpstan-ignore theCodingMachineSafe.function
        $clean = trim(preg_replace('/[\x00-\x1f\x7f\/\\\\]/', '-', $name) ?? '');

        return in_array($clean, ['', '.', '..'], true) ? 'file' : $clean;
    }
}

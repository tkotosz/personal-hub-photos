<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\OriginalPlace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/** A unit test: where an original belongs, and the names that can't stand in a path as they are. */
final class OriginalPlaceTest extends TestCase
{
    public function testTheMonthIsInUtc(): void
    {
        self::assertSame(
            'photos/originals/2025/12/beach.jpg',
            OriginalPlace::ofPhoto(new DateTimeImmutable('2026-01-01T00:30:00+01:00'), 'beach.jpg')->path,
        );
    }

    #[DataProvider('names')]
    public function testANameIsOneSegmentOfAPath(string $name, string $kept): void
    {
        self::assertSame("photos/originals/waiting/$kept", OriginalPlace::waiting($name)->path);
        self::assertSame(
            "photos/originals/unmatched/spring/$kept",
            OriginalPlace::unmatched('photos/imports/spring', $name)->path,
        );
    }

    /** @return iterable<array{string, string}> */
    public static function names(): iterable
    {
        yield ['tó (1).jpg', 'tó (1).jpg'];
        yield [' a/b\\c.jpg ', 'a-b-c.jpg'];
        yield ["a\nb.jpg", 'a-b.jpg'];
        yield ['..', 'file'];
        yield ['', 'file'];
    }

    #[DataProvider('numbered')]
    public function testANumberGoesBeforeTheEnding(string $name, string $numbered): void
    {
        self::assertSame("photos/originals/waiting/$numbered", OriginalPlace::waiting($name)->numbered(2)->path);
    }

    /** @return iterable<array{string, string}> */
    public static function numbered(): iterable
    {
        yield ['beach.jpg', 'beach (2).jpg'];
        yield ['a.b.jpg', 'a.b (2).jpg'];
        yield ['beach', 'beach (2)'];
        yield ['.beach', '.beach (2)'];
    }

    public function testAPhotosPlaceIsBetterThanAnyOther(): void
    {
        $waiting = OriginalPlace::waiting('a');
        $unmatched = OriginalPlace::unmatched('photos/imports/spring', 'a');
        $photo = OriginalPlace::at('photos/originals/2026/07/a');

        self::assertTrue($photo->isBetterThan($unmatched));
        self::assertTrue($unmatched->isBetterThan($waiting));
        self::assertFalse($waiting->isBetterThan($photo));
        self::assertFalse($photo->isBetterThan(OriginalPlace::at('photos/originals/2025/01/a')));
    }
}
